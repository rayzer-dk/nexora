<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit\Storefront;

use Commerce\Modules\Storefront\Infrastructure\CatalogCacheInvalidationSubscriber;
use Commerce\Modules\Storefront\Infrastructure\StorefrontCacheVersion;
use Commerce\Modules\Storefront\Projection\StorefrontFacetProjectionStore;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class CatalogCacheInvalidationTest extends TestCase
{
    public function testPrivateWorkspaceAndQueueMetadataDoNotInvalidateCatalogButProductWritesDo(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(3))->method('executeStatement')
            ->with('DELETE FROM mc_storefront_facet_projection')->willReturn(1);
        $version = new StorefrontCacheVersion(new ArrayAdapter());
        $original = $version->current();
        $subscriber = new CatalogCacheInvalidationSubscriber($version, new StorefrontFacetProjectionStore($db));
        $kernel = $this->createMock(HttpKernelInterface::class);
        foreach (['admin_account_workspace_save', 'admin_dashboard_layout_save', 'admin_catalog_saved_view_save', 'admin_ai_batch_start', 'admin_ai_batch_action', 'admin_ai_batch_review_reject'] as $route) {
            $request = Request::create('/admin/test', 'POST');
            $request->attributes->set('_route', $route);
            $subscriber->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            self::assertSame($original, $version->current());
        }
        foreach (['admin_catalog_product_edit', 'admin_ai_batch_run', 'admin_ai_batch_review_apply'] as $route) {
            $before = $version->current();
            $request = Request::create('/admin/test', 'POST');
            $request->attributes->set('_route', $route);
            $subscriber->onResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));
            self::assertNotSame($before, $version->current());
        }
    }
}
