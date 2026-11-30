<?php

declare(strict_types=1);

namespace Commerce\Modules\Forum\Http;

use Commerce\Modules\Forum\Application\ForumService;
use Commerce\Modules\Forum\Application\ForumCommunityService;
use Commerce\Modules\Forum\Application\ForumEngagementService;
use Commerce\Modules\Forum\Application\ForumMediaService;
use Commerce\Modules\Forum\Application\ForumNotificationService;
use Commerce\Modules\Forum\Application\ForumPollService;
use Commerce\Modules\Forum\Application\ForumAccessPolicy;
use Commerce\Modules\Forum\Application\ForumProfileService;
use Commerce\Modules\Forum\Application\ForumDirectMessageService;
use Commerce\Modules\Customer\Domain\CustomerUser;
use Commerce\Modules\Security\Spam\PublicFormSpamGuard;
use Commerce\Modules\Storefront\Infrastructure\StorefrontContextResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

final class ForumController extends AbstractController
{
    public function __construct(
        private readonly StorefrontContextResolver $contexts,
        private readonly ForumService $forum,
        private readonly ForumCommunityService $community,
        private readonly \Commerce\Modules\Forum\Application\ForumBookmarkService $bookmarks,
        private readonly ForumEngagementService $engagement,
        private readonly \Commerce\Modules\Forum\Application\ForumExperience $experience,
        private readonly ForumMediaService $media,
        private readonly ForumPollService $polls,
        private readonly ForumNotificationService $notifications,
        private readonly \Commerce\Modules\Forum\Application\ForumInboxService $inbox,
        private readonly \Commerce\Modules\Forum\Application\ForumStaffService $staff,
        private readonly ForumAccessPolicy $accessPolicy,
        private readonly ForumProfileService $profiles,
        private readonly ForumDirectMessageService $directMessages,
        private readonly PublicFormSpamGuard $spamGuard,
        private readonly \Commerce\Modules\Security\Captcha\CaptchaVerifier $captcha,
        private readonly \Commerce\Modules\Security\Bots\IpReputation $reputation,
    ) {
    }

    #[Route('/forum', name: 'storefront_forum_index', methods: ['GET'], priority: 250)]
    public function index(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->getUser();
        $customerId = $user instanceof CustomerUser ? $user->id() : null;
        $appearance = $this->experience->all($context->storeId);
        $view = (string) $request->query->get('view', $appearance['theme'] === 'compact' ? 'latest' : 'categories');
        $views = ['categories', 'latest', 'new', 'top', 'popular', 'unanswered', 'solved'];
        if ($customerId !== null) {
            $views[] = 'unread';
            $views[] = 'following';
        }
        if (!in_array($view, $views, true)) {
            $view = 'categories';
        }
        $boards = $this->forum->boards($context->storeId);
        $boardSlug = (string) $request->query->get('board', '');
        $boardId = null;
        foreach ($boards as $board) {
            if ($board['slug'] === $boardSlug) {
                $boardId = (int) $board['id'];
                break;
            }
        }
        if ($boardId === null || $view === 'categories') {
            $boardSlug = '';
            $boardId = null;
        }
        $page = $view === 'categories' ? 1 : max(1, min(10000, $request->query->getInt('page', 1)));
        $tag = $view === 'categories' ? '' : (\Commerce\Modules\Forum\Application\ForumTaxonomy::tags((string) $request->query->get('tag', ''))[0] ?? '');
        $feed = $this->forum->feed($context->storeId, $view === 'categories' ? 'latest' : $view, $page, $customerId, $boardId, $tag);
        $canonical = $this->generateUrl('storefront_forum_index', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL);
        return $this->render('@storefront/forum/index.html.twig', [
            'page_title' => \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.forum'),
            'store_name' => $context->storeName,
            'boards' => $boards,
            'latest_topics' => $view === 'categories' ? array_slice($feed['topics'], 0, 8) : $feed['topics'],
            'view' => $view,
            'views' => $views,
            'selected_board' => $boardSlug,
            'selected_tag' => $tag,
            'popular_tags' => $this->forum->popularTags($context->storeId),
            'page' => $page,
            'has_more' => $feed['has_more'],
            'is_forum_member' => $customerId !== null,
            'forum_experience' => $appearance,
            'forum_rights' => $this->experience->rights($context->storeId,$customerId),
            'overview' => $this->engagement->overview($context->storeId),
            'unread_count' => $this->presence($context->storeId),
            'notification_count' => $customerId !== null ? $this->inbox->count($context->storeId,$customerId) : 0,
            'seo_head' => [
                'canonical' => $canonical,
                'robots' => !$request->query->has('view') || $view === 'categories' ? 'index,follow,max-image-preview:large' : 'noindex,follow',
            ],
        ]);
    }

    #[Route('/forum/notifications', name: 'storefront_forum_notifications', methods: ['GET'], priority: 310)]
    public function notifications(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        $page = max(1,min(1000,$request->query->getInt('page',1)));
        $items = $this->inbox->list($context->storeId,$user->id(),$page);
        $response = $this->render('@storefront/forum/notifications.html.twig', [
            'page_title' => \Commerce\Core\I18n\CanonicalUiText::get('forum_notifications'),
            'store_name' => $context->storeName,
            'items' => array_slice($items,0,30),
            'page' => $page,
            'has_more' => count($items)>30 && $page<1000,
            'seo_head' => ['robots'=>'noindex,nofollow'],
        ]);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }

    #[Route('/forum/notifications/count', name: 'storefront_forum_notifications_count', methods: ['GET'], priority: 310)]
    public function notificationCount(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        $response = $this->json(['notifications'=>$this->inbox->count($context->storeId,$user->id()),'unread'=>$this->community->unreadCount($context->storeId,$user->id())]);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }

    #[Route('/forum/notifications/read-all', name: 'storefront_forum_notifications_read_all', methods: ['POST'], priority: 310)]
    public function notificationsReadAll(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        if (!$this->isCsrfTokenValid('forum_notifications_read_all',(string)$request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->inbox->readAll($context->storeId,$user->id());
        return $this->redirectToRoute('storefront_forum_notifications',[],303);
    }

    #[Route('/forum/bookmarks', name: 'storefront_forum_bookmarks', methods: ['GET'], priority: 310)]
    public function bookmarks(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        $page = max(1, min(1000, $request->query->getInt('page', 1)));
        $rows = $this->bookmarks->list($context->storeId, $user->id(), $page);
        $response = $this->render('@storefront/forum/bookmarks.html.twig', [
            'page_title' => \Commerce\Core\I18n\CanonicalUiText::get('forum_bookmarks'),
            'store_name' => $context->storeName,
            'items' => array_slice($rows, 0, 30),
            'page' => $page,
            'has_more' => count($rows) > 30 && $page < 1000,
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/bookmark', name: 'storefront_forum_post_bookmark', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+'], priority: 290)]
    public function bookmark(Request $request, int $id, string $slug, int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        if (!$this->isCsrfTokenValid('forum_bookmark_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->bookmarks->set($context->storeId, $user->id(), $id, $postId, $request->request->getBoolean('enabled'))) {
            throw $this->createNotFoundException();
        }
        if ($request->request->getBoolean('from_bookmarks')) {
            return $this->redirectToRoute('storefront_forum_bookmarks', [], 303);
        }
        return $this->redirect($this->generateUrl('storefront_forum_topic', ['id' => $id, 'slug' => $slug, 'page' => max(1, $request->request->getInt('page', 1))]) . '#post-' . $postId, 303);
    }

    #[Route('/forum/editor/preview', name: 'storefront_forum_editor_preview', methods: ['POST'], priority: 310)]
    public function editorPreview(Request $request, \Commerce\Modules\Forum\Application\ForumFormatter $formatter): Response
    {
        $this->requireCustomer();
        if (!$this->isCsrfTokenValid('forum_editor_preview', (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $body = (string) $request->request->get('body', '');
        if (strlen($body) > 80000 || mb_strlen($body) > 20000) {
            return $this->json(['error' => 'too_long'], 400);
        }
        $response = $this->json(['html' => $formatter->toHtml($body)]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/forum/rules', name: 'storefront_forum_rules', methods: ['GET'], priority: 310)]
    public function rules(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        return $this->render('@storefront/forum/rules.html.twig', [
            'page_title' => 'Forum rules',
            'store_name' => $context->storeName,
            'seo_head' => [
                'canonical' => $request->getSchemeAndHttpHost() . '/forum/rules',
                'robots' => 'index,follow,max-image-preview:large',
            ],
        ]);
    }

    #[Route('/forum/{slug}', name: 'storefront_forum_board', methods: ['GET'], requirements: ['slug' => '[a-z0-9][a-z0-9-]{0,159}'], priority: 240)]
    public function board(Request $request, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $board = $this->forum->board($context->storeId, $slug);
        if ($board === null) {
            throw $this->createNotFoundException();
        }
        $pages = max(1, (int) ceil($this->forum->topicCount((int) $board['id']) / 30));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));
        $user = $this->getUser();
        $customerId = $user instanceof CustomerUser ? $user->id() : null;
        $sort = in_array((string) $request->query->get('sort', 'activity'), ['activity', 'new', 'replies', 'views'], true) ? (string) $request->query->get('sort', 'activity') : 'activity';
        $this->presence($context->storeId);
        return $this->render('@storefront/forum/board.html.twig', [
            'page_title' => (string) $board['name'],
            'store_name' => $context->storeName,
            'board' => $board,
            'children' => array_values(array_filter($this->forum->boards($context->storeId), static fn (array $b): bool => (int) ($b['parent_id'] ?? 0) === (int) $board['id'])),
            'sort' => $sort,
            'topics' => $this->forum->topics((int) $board['id'], $page, 30, $customerId, $sort),
            'unread_count' => $customerId !== null ? $this->community->unreadCount($context->storeId, $customerId) : 0,
            'notification_count' => $customerId !== null ? $this->inbox->count($context->storeId,$customerId) : 0,
            'forum_nickname' => $customerId !== null ? $this->profiles->nickname($context->storeId, $customerId) : null,
            'current_customer_id' => $customerId,
            'compose_on_load' => $customerId !== null && $this->experience->allowed($context->storeId,$customerId,'topic') && $request->query->getBoolean('compose'),
            'forum_experience' => $this->experience->all($context->storeId),
            'forum_rights' => $this->experience->rights($context->storeId,$customerId),
            'page' => $page,
            'pages' => $pages,
            'form_rendered_at' => time(),
            'seo_head' => [
                'canonical' => $request->getSchemeAndHttpHost() . '/forum/' . $slug . ($page > 1 ? '?page=' . $page : ''),
                'robots' => 'index,follow,max-image-preview:large',
            ],
        ]);
    }

    #[Route('/forum/{slug}/topics', name: 'storefront_forum_topic_create', methods: ['POST'], requirements: ['slug' => '[a-z0-9][a-z0-9-]{0,159}'], priority: 260)]
    public function createTopic(Request $request, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $board = $this->forum->board($context->storeId, $slug);
        if ($board === null) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('forum_topic_' . (int) $board['id'], (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.sesiia_formy_zavershylas_povtorit_vidpravlennia'));
            return $this->redirectToRoute('storefront_forum_board', ['slug' => $slug]);
        }
        if (!$this->allowSessionPost($request)) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.zabahato_povidomlen_za_korotkyi_chas_sprobuite_trokh'));
            return $this->redirectToRoute('storefront_forum_board', ['slug' => $slug]);
        }
        $spam = $this->spamGuard->check(
            (string) $request->request->get('company', ''),
            $request->request->getInt('rendered_at', 0),
            time(),
            strlen((string) $request->getContent()),
        );
        if (!$spam->allowed || $this->reputation->risky((string) $request->getClientIp()) !== null || !$this->captcha->verify($request, 'forum')) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.povidomlennia_ne_proishlo_antyspam_perevirku'));
            return $this->redirectToRoute('storefront_forum_board', ['slug' => $slug]);
        }
        $user = $this->getUser();
        if (!$user instanceof CustomerUser) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('flash.forum_sign_in_topic'));
            return $this->redirectToRoute('customer_login');
        }
        try {
            $this->accessPolicy->assertCanParticipate($context->storeId, $user->id());
            $this->assertExperience($context->storeId,$user->id(),'topic');
            $topicId = $this->forum->createTopic(
                $context->storeId,
                $slug,
                $user->id(),
                $this->profiles->nickname($context->storeId, $user->id()),
                (string) $request->request->get('title', ''),
                (string) $request->request->get('body', ''),
                (string) $request->request->get('tags', ''),
            );
            $firstPostId = (int) $this->forum->firstPostId($topicId);
            $this->saveUploads($request, $firstPostId, $user->id());
            $pollQuestion = trim((string) $request->request->get('poll_question', ''));
            if ($pollQuestion !== '') {
                $this->polls->create($topicId, $pollQuestion, preg_split('/\R/u', (string) $request->request->get('poll_options', '')) ?: [], $request->request->getBoolean('poll_multiple'));
            }
            $this->rememberSessionPost($request);
            if ($this->forum->isPostPublished($firstPostId)) {
                try { $this->notifications->notifyPublishedReply($context->storeId,$firstPostId); } catch (Throwable) { /* Publication must not fail on notification delivery. */ }
                $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.topic_published'));
                $created = $this->forum->topic($context->storeId, $topicId);
                if (is_array($created)) {
                    return $this->redirectToRoute('storefront_forum_topic', ['id' => $topicId, 'slug' => (string) $created['slug']]);
                }
            } else {
                $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.temu_nadislano_na_moderatsiiu_pislia_perevirky_vona_'));
            }
        } catch (Throwable $e) {
            $this->addFlash('error', $this->safeMessage($e));
        }
        return $this->redirectToRoute('storefront_forum_board', ['slug' => $slug]);
    }

    #[Route('/forum/t/{id}/{slug}', name: 'storefront_forum_topic', methods: ['GET'], requirements: ['id' => '\\d+', 'slug' => '[a-z0-9][a-z0-9-]{0,239}'], priority: 270)]
    public function topic(Request $request, int $id, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $topic = $this->forum->topic($context->storeId, $id);
        if ($topic === null) {
            throw $this->createNotFoundException();
        }
        if ($slug !== (string) $topic['slug']) {
            return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => (string) $topic['slug']], 301);
        }
        $this->community->recordView($context->storeId, $id);
        $user = $this->getUser();
        $customerId = $user instanceof CustomerUser ? $user->id() : null;
        $pageSize = 30;
        $pages = max(1, (int) ceil(((int) ($topic['post_count'] ?? 0)) / $pageSize));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));
        $posts = $this->forum->posts($context->storeId, $id, $page, $pageSize, $customerId);
        $this->presence($context->storeId);
        $cards = $this->engagement->memberCards($context->storeId, array_map(static fn (array $p): int => (int) ($p['customer_id'] ?? 0), $posts));
        $unreadPosts = [];
        if ($customerId !== null) {
            $read = $this->community->readState($context->storeId,$id,$customerId);
            $visibleIds = [];
            foreach ($posts as $post) {
                if ($post['status'] !== 'published') {
                    continue;
                }
                $visibleIds[] = (int)$post['id'];
                if ((int)($post['customer_id'] ?? 0) !== $customerId && ($read === null || (string)($post['published_at'] ?? $post['created_at']) > (string)$read['read_at'])) {
                    $unreadPosts[] = (int)$post['id'];
                }
            }
            $this->inbox->readPosts($context->storeId,$customerId,$visibleIds);
            if ($page === $pages && $visibleIds !== []) {
                $this->community->markRead($context->storeId, $id, $customerId, max($visibleIds));
            }
        }
        return $this->render('@storefront/forum/topic.html.twig', [
            'page_title' => (string) $topic['title'],
            'store_name' => $context->storeName,
            'topic' => $topic,
            'posts' => $posts,
            'unread_posts' => $unreadPosts,
            'unread_count' => $customerId !== null ? $this->community->unreadCount($context->storeId,$customerId) : 0,
            'notification_count' => $customerId !== null ? $this->inbox->count($context->storeId,$customerId) : 0,
            'bookmarked_posts' => $customerId !== null ? $this->bookmarks->forTopic($context->storeId, $customerId, $id) : [],
            'related_topics' => array_slice(array_values(array_filter($this->forum->feed($context->storeId, 'latest', 1, $customerId, (int) $topic['board_id'])['topics'], static fn (array $item): bool => (int) $item['id'] !== $id)), 0, 5),
            'cards' => $cards,
            'forum_experience' => $this->experience->all($context->storeId),
            'forum_rights' => $this->experience->rights($context->storeId,$customerId),
            'reactions' => $this->engagement->reactions($context->storeId, array_map(static fn (array $p): int => (int)$p['id'], $posts), $customerId),
            'reaction_types' => array_keys(ForumEngagementService::REACTIONS),
            'attachments' => $this->media->forPosts(array_map(static fn (array $p): int => (int) $p['id'], $posts)),
            'poll' => $this->polls->forTopic($id, $customerId),
            'is_moderator' => $customerId !== null && $this->staff->isModerator($id, $customerId),
            'mentions' => $this->mentionMap($context->storeId, $posts),
            'page' => $page,
            'pages' => $pages,
            'current_customer_id' => $customerId,
            'forum_nickname' => $customerId !== null ? $this->profiles->nickname($context->storeId, $customerId) : null,
            'is_subscribed' => $customerId !== null ? $this->community->isSubscribed($context->storeId, $id, $customerId) : false,
            'form_rendered_at' => time(),
            'seo_head' => [
                'canonical' => $request->getSchemeAndHttpHost() . '/forum/t/' . $id . '/' . $slug . ($page > 1 ? '?page=' . $page : ''),
                'robots' => 'index,follow,max-image-preview:large',
            ],
        ]);
    }

    #[Route('/forum/t/{id}/{slug}/reply', name: 'storefront_forum_reply', methods: ['POST'], requirements: ['id' => '\\d+', 'slug' => '[a-z0-9][a-z0-9-]{0,239}'], priority: 280)]
    public function reply(Request $request, int $id, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $topic = $this->forum->topic($context->storeId, $id);
        if ($topic === null) {
            throw $this->createNotFoundException();
        }
        $target = ['id' => $id, 'slug' => (string) $topic['slug']];
        if (!$this->isCsrfTokenValid('forum_reply_' . $id, (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.sesiia_formy_zavershylas_povtorit_vidpravlennia'));
            return $this->redirectToRoute('storefront_forum_topic', $target);
        }
        if (!$this->allowSessionPost($request)) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.zabahato_povidomlen_za_korotkyi_chas_sprobuite_trokh'));
            return $this->redirectToRoute('storefront_forum_topic', $target);
        }
        $spam = $this->spamGuard->check(
            (string) $request->request->get('company', ''),
            $request->request->getInt('rendered_at', 0),
            time(),
            strlen((string) $request->getContent()),
        );
        if (!$spam->allowed || $this->reputation->risky((string) $request->getClientIp()) !== null || !$this->captcha->verify($request, 'forum')) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.povidomlennia_ne_proishlo_antyspam_perevirku'));
            return $this->redirectToRoute('storefront_forum_topic', $target);
        }
        $user = $this->getUser();
        if (!$user instanceof CustomerUser) {
            $this->addFlash('error', \Commerce\Core\I18n\CanonicalUiText::get('flash.forum_sign_in_reply'));
            return $this->redirectToRoute('customer_login');
        }
        try {
            $this->accessPolicy->assertCanParticipate($context->storeId, $user->id());
            $this->assertExperience($context->storeId,$user->id(),'reply');
            $postId = $this->forum->createReply(
                $context->storeId,
                $id,
                $user->id(),
                $this->profiles->nickname($context->storeId, $user->id()),
                (string) $request->request->get('body', ''),
                $request->request->getInt('reply_to_post_id') ?: null,
            );
            $this->saveUploads($request, $postId, $user->id());
            $this->rememberSessionPost($request);
            if ($this->forum->isPostPublished($postId)) {
                $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.reply_published'));
                try {
                    $this->notifications->notifyPublishedReply($context->storeId, $postId);
                } catch (Throwable) {
                    // Notification delivery is asynchronous and must never block posting.
                }

                return $this->redirect($this->generateUrl('storefront_forum_topic', $target) . '#post-' . $postId);
            }
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.vidpovid_nadislano_na_moderatsiiu'));
        } catch (Throwable $e) {
            $this->addFlash('error', $this->safeMessage($e));
        }
        return $this->redirectToRoute('storefront_forum_topic', $target);
    }

    #[Route('/forum/member/{id}', name: 'storefront_forum_member', methods: ['GET'], requirements: ['id' => '\\d+'], priority: 295)]
    public function member(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $member = $this->profiles->publicProfile($context->storeId, $id);
        if ($member === null) {
            throw $this->createNotFoundException();
        }
        $member['stats'] = $this->community->memberStats($context->storeId, $id);
        $member['karma'] = $this->engagement->memberCards($context->storeId, [$id])[$id];
        $viewer = $this->getUser();
        return $this->render('@storefront/forum/member.html.twig', [
            'page_title' => (string) $member['nickname'],
            'store_name' => $context->storeName,
            'member' => $member,
            'can_give_karma' => $viewer instanceof CustomerUser && $viewer->id() !== $id && $this->accessPolicy->canParticipate($context->storeId, $viewer->id()) && !$this->engagement->hasGivenKarma($context->storeId, $viewer->id(), $id),
            'can_message' => $viewer instanceof CustomerUser && $viewer->id() !== $id && (int)($member['allow_private_messages'] ?? 0) === 1 && $this->accessPolicy->canParticipate($context->storeId, $viewer->id()) && $this->experience->allowed($context->storeId,$viewer->id(),'message'),
            'activity' => $this->community->memberRecentActivity($context->storeId, $id),
            'seo_head' => [
                'canonical' => $request->getSchemeAndHttpHost() . '/forum/member/' . $id,
                'robots' => 'noindex,follow',
            ],
        ]);
    }

    #[Route('/forum/member/{id}/karma', name: 'storefront_forum_member_karma', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 295)]
    public function giveKarma(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_karma_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->profiles->publicProfile($context->storeId, $id) === null) {
            throw $this->createNotFoundException();
        }
        $this->engagement->giveKarma($context->storeId, $user->id(), $id);
        return $this->redirectToRoute('storefront_forum_member', ['id'=>$id], 303);
    }

    #[Route('/forum/following', name: 'storefront_forum_following', methods: ['GET'], priority: 295)]
    public function following(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireCustomer();
        return $this->render('@storefront/forum/following.html.twig', [
            'page_title' => 'Followed forum topics',
            'store_name' => $context->storeName,
            'topics' => $this->community->followedTopics($context->storeId, $user->id()),
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
    }

    #[Route('/forum/profile', name: 'storefront_forum_profile', methods: ['GET', 'POST'], priority: 296)]
    public function profile(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('forum_profile', (string) $request->request->get('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $this->profiles->getOrCreate($context->storeId, $user->id());
                $avatar = $request->files->get('avatar');
                if ($request->request->getBoolean('remove_avatar')) {
                    $this->media->removeAvatar($context->storeId, $user->id());
                } elseif ($avatar instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $this->media->saveAvatar($context->storeId, $user->id(), $avatar);
                } elseif ($request->request->get('avatar_preset', '') !== '') {
                    $this->media->selectAvatar($context->storeId, $user->id(), (string) $request->request->get('avatar_preset'));
                }
                $this->profiles->update(
                    $context->storeId,
                    $user->id(),
                    (string) $request->request->get('nickname', ''),
                    (string) $request->request->get('bio', ''),
                    $request->request->getBoolean('show_email'),
                    $request->request->getBoolean('show_phone'),
                    $request->request->getBoolean('allow_private_messages'),
                );
                $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.forum_profile_updated'));
            } catch (\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            }
            return $this->redirectToRoute('storefront_forum_profile');
        }
        return $this->render('@storefront/forum/profile.html.twig', [
            'page_title' => 'Forum profile',
            'store_name' => $context->storeName,
            'profile' => $this->profiles->getOrCreate($context->storeId, $user->id()),
            'avatar_presets' => ForumMediaService::AVATAR_PRESETS,
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
    }

    #[Route('/forum/messages', name: 'storefront_forum_messages', methods: ['GET'], priority: 296)]
    public function messages(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        return $this->render('@storefront/forum/messages.html.twig', [
            'page_title' => 'Private messages',
            'store_name' => $context->storeName,
            'threads' => $this->directMessages->threads($context->storeId, $user->id()),
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
    }

    #[Route('/forum/messages/{id}', name: 'storefront_forum_message_thread', methods: ['GET'], requirements: ['id' => '\\d+'], priority: 297)]
    public function messageThread(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        $data = $this->directMessages->thread($context->storeId, $id, $user->id());
        if ($data === null) {
            throw $this->createNotFoundException();
        }
        return $this->render('@storefront/forum/message_thread.html.twig', [
            'page_title' => 'Private conversation',
            'store_name' => $context->storeName,
            'thread' => $data['thread'],
            'messages' => $data['messages'],
            'current_customer_id' => $user->id(),
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
    }

    #[Route('/forum/member/{id}/message', name: 'storefront_forum_message_start', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 297)]
    public function startMessage(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->experience->allowed($context->storeId,$user->id(),'message')) { throw $this->createAccessDeniedException(); }
        if (!$this->isCsrfTokenValid('forum_message_start_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->directMessages->send($context->storeId, $user->id(), $id, (string) $request->request->get('body', ''));
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.pm_sent'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('storefront_forum_messages');
    }

    #[Route('/forum/messages/{id}/reply', name: 'storefront_forum_message_reply', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 297)]
    public function replyMessage(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->experience->allowed($context->storeId,$user->id(),'message')) { throw $this->createAccessDeniedException(); }
        if (!$this->isCsrfTokenValid('forum_message_reply_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $data = $this->directMessages->thread($context->storeId, $id, $user->id());
        if ($data === null) {
            throw $this->createNotFoundException();
        }
        try {
            $this->directMessages->send($context->storeId, $user->id(), (int) $data['thread']['other_customer_id'], (string) $request->request->get('body', ''));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('storefront_forum_message_thread', ['id' => $id]);
    }

    #[Route('/forum/messages/{threadId}/block/{memberId}', name: 'storefront_forum_message_block', methods: ['POST'], requirements: ['threadId' => '\\d+', 'memberId' => '\\d+'], priority: 297)]
    public function blockMember(Request $request, int $threadId, int $memberId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_block_' . $memberId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->directMessages->block($context->storeId, $user->id(), $memberId);
        $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.member_blocked'));
        return $this->redirectToRoute('storefront_forum_message_thread', ['id' => $threadId]);
    }

    #[Route('/forum/messages/{threadId}/report/{messageId}', name: 'storefront_forum_message_report', methods: ['POST'], requirements: ['threadId' => '\\d+', 'messageId' => '\\d+'], priority: 297)]
    public function reportMessage(Request $request, int $threadId, int $messageId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_dm_report_' . $messageId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->directMessages->report($context->storeId, $messageId, $user->id(), (string) $request->request->get('reason', 'other'), (string) $request->request->get('details', ''));
        $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.pm_reported'));
        return $this->redirectToRoute('storefront_forum_message_thread', ['id' => $threadId]);
    }

    #[Route('/forum/search', name: 'storefront_forum_search', methods: ['GET'], priority: 290)]
    public function search(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $query = mb_substr(trim((string) $request->query->get('q', '')), 0, 200);
        $boards = $this->forum->boards($context->storeId);
        $board = (string) $request->query->get('board', '');
        $board = in_array($board, array_column($boards, 'slug'), true) ? $board : '';
        $filters = [
            'board' => $board,
            'tag' => \Commerce\Modules\Forum\Application\ForumTaxonomy::tags((string) $request->query->get('tag', ''))[0] ?? '',
            'scope' => (string) $request->query->get('scope', 'all'),
            'state' => (string) $request->query->get('state', ''),
            'sort' => (string) $request->query->get('sort', 'activity'),
            'days' => $request->query->getInt('days', 0),
        ];
        foreach (['scope' => ['all','title','body'], 'state' => ['','solved','unsolved','unanswered'], 'sort' => ['activity','new','views','replies'], 'days' => [0,7,30,90,365]] as $key => $allowed) {
            if (!in_array($filters[$key], $allowed, true)) {
                $filters[$key] = $allowed[0];
            }
        }
        $searched = $request->query->has('q') || $board !== '' || $filters['tag'] !== '';
        $page = max(1, min(1000, $request->query->getInt('page', 1)));
        $results = $searched ? $this->community->search($context->storeId, $query, 31, $filters, ($page - 1) * 30) : [];
        return $this->render('@storefront/forum/search.html.twig', [
            'page_title' => \Commerce\Core\I18n\CanonicalUiText::get('forum_search'),
            'store_name' => $context->storeName,
            'query' => $query,
            'boards' => $boards,
            'filters' => $filters,
            'searched' => $searched,
            'page' => $page,
            'has_more' => count($results) > 30 && $page < 1000,
            'results' => array_slice($results, 0, 30),
            'seo_head' => ['robots' => 'noindex,follow'],
        ]);
    }

    #[Route('/forum/t/{id}/{slug}/subscription', name: 'storefront_forum_subscription', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 290)]
    public function subscription(Request $request, int $id, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_subscription_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $enabled = (string) $request->request->get('enabled', '1') === '1';
        $this->community->setSubscription($context->storeId, $id, $user->id(), $enabled);
        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug]);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/vote', name: 'storefront_forum_post_vote', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+'], priority: 290)]
    public function vote(Request $request, int $id, string $slug, int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->experience->allowed($context->storeId,$user->id(),'react')) { throw $this->createAccessDeniedException(); }
        if (!$this->isCsrfTokenValid('forum_vote_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->engagement->vote($context->storeId, $postId, $user->id(), (string) $request->request->get('direction', 'up'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirect($this->generateUrl('storefront_forum_topic', ['id' => $id, 'slug' => $slug]) . '#post-' . $postId, 303);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/react', name: 'storefront_forum_post_react', methods: ['POST'], requirements: ['id'=>'\\d+','postId'=>'\\d+'], priority:290)]
    public function react(Request $request,int $id,string $slug,int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->experience->allowed($context->storeId,$user->id(),'react')) { throw $this->createAccessDeniedException(); }
        if (!$this->isCsrfTokenValid('forum_react_' . $postId,(string)$request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->engagement->react($context->storeId,$id,$postId,$user->id(),(string)$request->request->get('reaction'))) {
            throw $this->createAccessDeniedException();
        }
        return $this->redirect($this->generateUrl('storefront_forum_topic',['id'=>$id,'slug'=>$slug,'page'=>max(1,$request->request->getInt('page',1))]) . '#post-' . $postId,303);
    }

    #[Route('/forum/t/{id}/{slug}/poll/{pollId}/vote', name: 'storefront_forum_poll_vote', methods: ['POST'], requirements: ['id' => '\\d+', 'pollId' => '\\d+'], priority: 290)]
    public function pollVote(Request $request, int $id, string $slug, int $pollId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_poll_' . $pollId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->polls->vote($pollId, $user->id(), array_map('intval', (array) $request->request->all('option')));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirect($this->generateUrl('storefront_forum_topic', ['id' => $id, 'slug' => $slug]) . '#poll', 303);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/solution', name: 'storefront_forum_post_solution', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+'], priority: 290)]
    public function solution(Request $request, int $id, string $slug, int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_solution_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->engagement->setSolution($context->storeId, $id, $postId, $user->id());
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirect($this->generateUrl('storefront_forum_topic', ['id' => $id, 'slug' => $slug]) . '#post-' . $postId, 303);
    }

    #[Route('/forum/member/{id}/report', name: 'storefront_forum_member_report', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 290)]
    public function reportMember(Request $request, int $id): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_member_report_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->community->reportMember($context->storeId, $id, $user->id(), (string) $request->request->get('reason', 'other'), (string) $request->request->get('details', ''));
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.report_sent'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('storefront_forum_member', ['id' => $id]);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/moderate/{action}', name: 'storefront_forum_post_moderate', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+', 'action' => 'hide|delete'], priority: 290)]
    public function moderatePost(Request $request, int $id, string $slug, int $postId, string $action): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_mod_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $reason = (string) $request->request->get('reason', '');
            $this->staff->moderatorPostAction($context->storeId, $id, $postId, $user->id(), $action, $reason);
            if ($action === 'hide') {
                try {
                    $this->notifications->notifyPostHidden($context->storeId, $postId, $reason);
                } catch (Throwable) {
                    // The notice is a courtesy and never blocks moderation.
                }
            }
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.moderated'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug]);
    }

    #[Route('/forum/t/{id}/{slug}/header', name: 'storefront_forum_topic_header', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 290)]
    public function topicHeader(Request $request, int $id, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_topic_tools_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->staff->moderatorSetHeader($context->storeId, $id, $user->id(), (string) $request->request->get('header', ''));
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.header_saved'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug], 303);
    }

    #[Route('/forum/t/{id}/{slug}/slow-mode', name: 'storefront_forum_topic_slow_mode', methods: ['POST'], requirements: ['id' => '\\d+'], priority: 290)]
    public function topicSlowMode(Request $request, int $id, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_topic_tools_' . $id, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->staff->moderatorSetSlowMode($context->storeId, $id, $user->id(), $request->request->getInt('seconds'));
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('forum.runtime.slow_mode_saved'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug], 303);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/report', name: 'storefront_forum_post_report', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+'], priority: 290)]
    public function report(Request $request, int $id, string $slug, int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_report_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->community->reportPost(
            $context->storeId,
            $postId,
            $user->id(),
            (string) $request->request->get('reason', 'other'),
            (string) $request->request->get('details', ''),
        );
        try {
            $this->notifications->notifyPostReported($context->storeId, $postId, (string) $request->request->get('reason', 'other'));
        } catch (Throwable) {
            // Moderators also see the report in the admin queue.
        }
        $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.forum_report_sent'));
        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug], 303);
    }

    #[Route('/forum/t/{id}/{slug}/posts/{postId}/edit', name: 'storefront_forum_post_edit', methods: ['POST'], requirements: ['id' => '\\d+', 'postId' => '\\d+'], priority: 290)]
    public function editPost(Request $request, int $id, string $slug, int $postId): Response
    {
        $context = $this->contexts->resolve($request);
        $user = $this->requireForumParticipant($context->storeId);
        if (!$this->isCsrfTokenValid('forum_edit_' . $postId, (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->community->editOwnPost($context->storeId, $postId, $user->id(), (string) $request->request->get('body', ''));
            $this->addFlash('success', \Commerce\Core\I18n\CanonicalUiText::get('flash.post_updated'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('storefront_forum_topic', ['id' => $id, 'slug' => $slug], 303);
    }

    /** Marks a signed-in member as present and returns the number of topics with news for them. */
    private function presence(int $storeId): int
    {
        $user = $this->getUser();
        if (!$user instanceof CustomerUser) {
            return 0;
        }
        $this->engagement->touch($user->id());

        return $this->community->unreadCount($storeId, $user->id());
    }

    private function saveUploads(Request $request, int $postId, int $customerId): void
    {
        $files = array_values(array_filter((array) $request->files->get('images', []), static fn (mixed $f): bool => $f instanceof \Symfony\Component\HttpFoundation\File\UploadedFile));
        if ($files !== [] && $postId > 0) {
            $this->media->attach($postId, $customerId, $files);
        }
    }

    /**
     * @param list<array<string,mixed>> $posts
     * @return array<string,string> lower-case nickname => member page
     */
    private function mentionMap(int $storeId, array $posts): array
    {
        $names = [];
        foreach ($posts as $post) {
            if (preg_match_all('/(?:^|[\s(])@([\p{L}\p{N}_-]{2,64})/u', (string) ($post['body_text'] ?? ''), $found) > 0) {
                foreach ($found[1] as $name) {
                    $names[mb_strtolower($name, 'UTF-8')] = true;
                }
            }
        }

        return $this->community->memberUrls($storeId, array_keys($names), fn (int $id): string => $this->generateUrl('storefront_forum_member', ['id' => $id]));
    }

    private function assertExperience(int $storeId,int $customerId,string $action): void
    {
        if (!$this->experience->allowed($storeId,$customerId,$action)) {
            throw new \DomainException(\Commerce\Core\I18n\CanonicalUiText::get('forum_rank_required'));
        }
    }

    private function requireForumParticipant(int $storeId): CustomerUser
    {
        $user = $this->requireCustomer();
        try {
            $this->accessPolicy->assertCanParticipate($storeId, $user->id());
        } catch (\DomainException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }
        return $user;
    }

    private function requireCustomer(): CustomerUser
    {
        $user = $this->getUser();
        if (!$user instanceof CustomerUser) {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function allowSessionPost(Request $request): bool
    {
        $session = $request->getSession();
        $now = time();
        $timestamps = array_values(array_filter((array) $session->get('forum_post_times', []), static fn (mixed $time): bool => is_int($time) && $time >= $now - 600));
        return count($timestamps) < 5;
    }

    private function rememberSessionPost(Request $request): void
    {
        $session = $request->getSession();
        $now = time();
        $timestamps = array_values(array_filter((array) $session->get('forum_post_times', []), static fn (mixed $time): bool => is_int($time) && $time >= $now - 600));
        $timestamps[] = $now;
        $session->set('forum_post_times', $timestamps);
    }

    private function safeMessage(Throwable $e): string
    {
        if ($e instanceof \DomainException || $e instanceof \InvalidArgumentException) {
            $message = preg_replace('/[\r\n\t]+/', ' ', $e->getMessage()) ?: \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.ne_vdalosia_zberehty_povidomlennia');
            return mb_substr($message, 0, 400, 'UTF-8');
        }
        return \Commerce\Core\I18n\CanonicalUiText::get('php.modules.forum.http.forumcontroller.povidomlennia_ne_zberezheno_sprobuite_shche_raz');
    }
}
