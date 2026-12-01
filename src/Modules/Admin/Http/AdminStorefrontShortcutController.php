<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Http;

use Commerce\Modules\Admin\Authorization\AdminAuthorizationService;
use Commerce\Modules\Admin\Authorization\AdminPermissionCatalog;
use Commerce\Modules\Admin\Domain\AdminUser;
use Commerce\Modules\Storefront\Infrastructure\StorefrontContextResolver;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/** The public storefront never embeds authenticated admin state into cacheable HTML. */
final class AdminStorefrontShortcutController extends AbstractController
{
    public function __construct(
        private readonly StorefrontContextResolver $storefront,
        private readonly AdminAuthorizationService $authorization,
        private readonly Connection $db,
    ) {
    }

    #[Route('/admin/api/storefront-target', name: 'admin_api_storefront_target', methods: ['GET'])]
    public function target(Request $request): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $user = $this->getUser();
        $storeId = $this->storefront->storeIdForRequest($request);
        if (!$request->isXmlHttpRequest() || !$user instanceof AdminUser || $storeId === null
            || !$this->authorization->isGranted($user, AdminPermissionCatalog::DASHBOARD_VIEW, $storeId)) {
            return new JsonResponse(['href' => null], 403, $headers);
        }

        $kind = $request->query->getString('kind');
        $reference = $request->query->getString('ref');
        $locale = $request->query->getString('locale');
        $params = ['store_id' => $storeId];
        if (strlen($locale) <= 16 && (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM mc_store_locale WHERE store_id=? AND locale_code=? AND enabled=1',
            [$storeId, $locale],
        ) === 1) {
            $params['locale'] = $locale;
        }
        $href = $this->generateUrl('admin_dashboard', $params);
        if (Uuid::isValid($reference)) {
            $binary = Uuid::fromString($reference)->toBinary();
            if (in_array($kind, ['product', 'category'], true)
                && $this->authorization->isGranted($user, AdminPermissionCatalog::CATALOG_MANAGE, $storeId)
                && (int) $this->db->fetchOne(
                    'SELECT COUNT(*) FROM mc_seo_route WHERE store_id=? AND entity_type=? AND entity_public_id=?',
                    [$storeId, $kind, $binary],
                ) > 0) {
                $href = $this->generateUrl($kind === 'product' ? 'admin_catalog_product_edit' : 'admin_catalog_category_edit',
                    ['publicId' => $reference] + $params);
            } elseif (in_array($kind, ['cms_page', 'blog_article'], true)
                && $this->authorization->isGranted($user, AdminPermissionCatalog::CONTENT_MANAGE, $storeId)) {
                $id = (int) $this->db->fetchOne(
                    'SELECT id FROM mc_content_entry WHERE store_id=? AND public_id=? AND content_type=?',
                    [$storeId, $binary, $kind === 'cms_page' ? 'page' : 'article'],
                );
                if ($id > 0) {
                    $href = $kind === 'cms_page'
                        ? $this->generateUrl('admin_content_page_edit', ['ref' => (string) $id] + $params)
                        : $this->generateUrl('admin_content_blog_edit', ['id' => $id] + $params);
                }
            }
        }

        return new JsonResponse(['href' => $href], 200, $headers);
    }
}
