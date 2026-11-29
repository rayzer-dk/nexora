<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Http;

use Commerce\Modules\Storefront\Application\LandingContent;
use Commerce\Modules\Storefront\Application\LandingPageStore;
use Commerce\Modules\Storefront\Infrastructure\StorefrontContextResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LandingPageController extends AbstractController
{
    public function __construct(private readonly StorefrontContextResolver $contexts, private readonly LandingPageStore $pages, private readonly LandingContent $landing, private readonly \Commerce\Modules\Storefront\Infrastructure\LocalePrefixes $prefixes)
    {
    }

    #[Route('/landing/{slug}', name: 'storefront_landing_page', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'], priority: 100)]
    public function show(Request $request, string $slug): Response
    {
        $context = $this->contexts->resolve($request);
        $page = $this->pages->get($context->storeId, $slug);
        $variant = $page['locales'][$context->locale] ?? null;
        if (!is_array($variant) || empty($variant['published'])) {
            throw $this->createNotFoundException();
        }
        $content = $this->landing->fromSaved($context->locale, (array) ($variant['content'] ?? []));
        $seo = (array) ($variant['seo'] ?? []);
        $canonical = $this->generateUrl('storefront_landing_page', ['slug' => $slug], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL);
        $map = $this->prefixes->forStore($context->storeId);
        $alternates = [];
        foreach ((array) ($page['locales'] ?? []) as $language => $translation) {
            if (!is_array($translation) || empty($translation['published']) || empty($translation['seo']['index'])) {
                continue;
            }
            if ($language !== $map['default'] && !isset($map['prefixes'][$language])) {
                continue;
            }
            $alternates[$language] = $request->getSchemeAndHttpHost() . $this->prefixes->prefixOf($context->storeId, $language) . '/landing/' . $slug;
        }
        if (isset($alternates[$map['default']])) {
            $alternates['x-default'] = $alternates[$map['default']];
        }
        $response = $this->render('@storefront/landing.html.twig', [
            'page_title' => $content['hero']['title'],
            'store_name' => $context->storeName,
            'site_mode' => 'landing',
            'site_features' => [],
            'landing' => $content,
            'seo_head' => [
                'title' => ($seo['title'] ?? '') ?: $content['hero']['title'],
                'description' => ($seo['description'] ?? '') ?: $content['hero']['subtitle'],
                'canonical' => $canonical,
                'robots' => !empty($seo['index']) ? 'index,follow,max-image-preview:large' : 'noindex,nofollow',
                'type' => 'website',
                'hreflang' => !empty($seo['index']) ? $alternates : [],
            ],
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        if (empty($seo['index'])) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        return $response;
    }
}
