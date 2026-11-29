<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Http;

use Commerce\Core\I18n\CanonicalUiText;
use Commerce\Modules\Storefront\Application\LandingContent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LandingAdminController extends AbstractController
{
    public function __construct(private readonly AdminContextResolver $contexts, private readonly LandingContent $landing)
    {
    }

    #[Route('/admin/appearance/landing', name: 'admin_appearance_landing', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $context = $this->contexts->resolve($request);
        $locale = $this->locale((string) $request->query->get('locale', $context->locale));

        return $this->render('@storefront/admin/appearance/landing.html.twig', [
            'locale' => $locale,
            'locales' => LandingContent::LOCALES,
            'content' => $this->landing->forLocale($locale),
            'icons' => LandingContent::FEATURE_ICONS,
        ]);
    }

    #[Route('/admin/appearance/landing/save', name: 'admin_appearance_landing_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $this->contexts->resolve($request);
        if (!$this->isCsrfTokenValid('admin_landing', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException(CanonicalUiText::get('common.security.invalid_csrf'));
        }
        $locale = $this->locale((string) $request->request->get('locale', ''));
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
