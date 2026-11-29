<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Http;

use Commerce\Core\I18n\CanonicalUiText;
use Commerce\Modules\Storefront\Application\LandingContent;
use Commerce\Modules\Storefront\Application\LandingPageStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LandingAdminController extends AbstractController
{
    public function __construct(private readonly AdminContextResolver $contexts, private readonly LandingContent $landing, private readonly LandingPageStore $pages)
    {
    }

    #[Route('/admin/appearance/landing', name: 'admin_appearance_landing', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $locale = $this->locale((string) $request->query->get('locale', $context->locale));

        $slug = (string) $request->query->get('page', '');
        $page = $slug !== '' ? $this->pages->get($context->storeId, $slug) : null;
        if ($slug !== '' && $page === null) {
            throw $this->createNotFoundException();
        }
        $variant = (array) ($page['locales'][$locale] ?? []);

        return $this->render('@storefront/admin/appearance/landing.html.twig', [
            'locale' => $locale,
            'locales' => LandingContent::LOCALES,
            'content' => $page === null ? $this->landing->forLocale($locale) : $this->landing->fromSaved($locale, (array) ($variant['content'] ?? [])),
            'landing_pages' => $this->pages->list($context->storeId),
            'landing_slug' => $slug,
            'landing_page' => $page,
            'landing_variant' => $variant,
            'landing_store' => $context->storeId,
            'icons' => LandingContent::FEATURE_ICONS,
        ]);
    }

    #[Route('/admin/appearance/landing/create', name: 'admin_appearance_landing_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        if (!$this->isCsrfTokenValid('admin_landing', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException(CanonicalUiText::get('common.security.invalid_csrf'));
        }
        $locale = $this->locale((string) $request->request->get('locale', ''));
        $slug = strtolower(trim((string) $request->request->get('slug', '')));
        if (!$this->pages->create($context->storeId, $slug, (string) $request->request->get('name', ''))) {
            $this->addFlash('error', CanonicalUiText::get('admin.landing.pages.invalid_slug'));
            return $this->redirectToRoute('admin_appearance_landing', ['locale' => $locale, 'store_id' => $context->storeId]);
        }
        return $this->redirectToRoute('admin_appearance_landing', ['locale' => $locale, 'page' => $slug, 'store_id' => $context->storeId]);
    }

    #[Route('/admin/appearance/landing/save', name: 'admin_appearance_landing_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        if (!$this->isCsrfTokenValid('admin_landing', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException(CanonicalUiText::get('common.security.invalid_csrf'));
        }
        $locale = $this->locale((string) $request->request->get('locale', ''));
        $slug = (string) $request->request->get('page', '');
        if ($slug !== '') {
            $input = $request->request->all();
            $reset = $request->request->has('reset');
            $saved = $this->pages->save($context->storeId, $slug, $locale, $reset ? [] : $this->landing->clean($locale, $input), $reset ? [] : (array) ($input['seo'] ?? []), !$reset && !empty($input['published']));
            if (!$saved) {
                throw $this->createNotFoundException();
            }
            $this->addFlash('success', CanonicalUiText::get($reset ? 'admin.landing.reset_done' : 'admin.landing.saved'));
            return $this->redirectToRoute('admin_appearance_landing', ['locale' => $locale, 'page' => $slug, 'store_id' => $context->storeId]);
        }
        if ($request->request->has('reset')) {
            $this->landing->reset($locale);
            $this->addFlash('success', CanonicalUiText::get('admin.landing.reset_done'));
        } else {
            $this->landing->save($locale, $request->request->all());
            $this->addFlash('success', CanonicalUiText::get('admin.landing.saved'));
        }

        return $this->redirectToRoute('admin_appearance_landing', ['locale' => $locale]);
    }

    #[Route('/admin/appearance/landing/preview', name: 'admin_appearance_landing_preview', methods: ['POST'])]
    public function preview(Request $request): Response
    {
        $this->contexts->resolve($request);
        if (!$this->isCsrfTokenValid('admin_landing', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException(CanonicalUiText::get('common.security.invalid_csrf'));
        }
        $locale = $this->locale((string) $request->request->get('locale', ''));
        $request->setLocale($locale);
        $response = $this->render('@storefront/landing.html.twig', [
            'page_title' => CanonicalUiText::get('admin.landing.preview.title'),
            'site_mode' => 'landing',
            'site_features' => [],
            'landing_preview' => true,
            'landing' => $this->landing->preview($locale, $request->request->all()),
            'seo_head' => ['robots' => 'noindex,nofollow'],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function locale(string $value): string
    {
        return in_array($value, LandingContent::LOCALES, true) ? $value : 'uk-UA';
    }
}
