<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Infrastructure;

use Commerce\Modules\Storefront\Projection\StorefrontFacetProjectionStore;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Conservatively invalidate catalog data on admin writes, except verified non-catalog mutations. */
final readonly class CatalogCacheInvalidationSubscriber implements EventSubscriberInterface
{
    public function __construct(private StorefrontCacheVersion $version, private StorefrontFacetProjectionStore $facets)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onResponse', -80]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return;
        }
        $route = (string) $request->attributes->get('_route', '');
        if (!str_starts_with($route, 'admin_') || in_array($route, ['admin_login', 'admin_logout', 'admin_login_forgot', 'admin_login_recover'], true)) {
            return;
        }
        // These exact routes only change private admin presentation or AI queue metadata.
        // Do not use a prefix exclusion: new admin mutations must still invalidate by default.
        if (in_array($route, [
            'admin_account_workspace_save', 'admin_account_quick_links_add', 'admin_account_quick_links_remove',
            'admin_account_profile', 'admin_account_password', 'admin_dashboard_layout_save',
            'admin_catalog_saved_view_save', 'admin_catalog_saved_view_delete',
            'admin_order_saved_view_save', 'admin_order_saved_view_delete',
            'admin_interface_language',
            // Queue creation, pause/resume/cancel/retry and rejection do not write product texts.
            // Keep processing and applying AI results on the conservative invalidation path.
            'admin_ai_batch_start', 'admin_ai_batch_action', 'admin_ai_batch_review_reject',
        ], true)) {
            return;
        }
        if ($event->getResponse()->getStatusCode() >= 400) {
            return;
        }
        $this->version->bump();
        $this->facets->clear();
    }
}
