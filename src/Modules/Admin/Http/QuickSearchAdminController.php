<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Http;

use Commerce\Modules\Admin\Authorization\AdminAuthorizationService;
use Commerce\Modules\Admin\Authorization\AdminPermissionCatalog;
use Commerce\Modules\Admin\Domain\AdminUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Data search behind Ctrl+K: products, orders and customers by what the merchant types. Each kind is
 * returned only when the signed-in admin may view it, so the palette never leaks more than the lists do.
 */
final class QuickSearchAdminController extends AbstractController
{
    private const LIMIT = 5;

    public function __construct(private readonly AdminContextResolver $contexts, private readonly Connection $db, private readonly AdminAuthorizationService $authorization)
    {
    }

    #[Route('/admin/api/quick-search', name: 'admin_api_quick_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->getUser();
        $query = trim((string) $request->query->get('q', ''));
        if (!$user instanceof AdminUser || mb_strlen($query) < 2 || mb_strlen($query) > 60) {
            return new JsonResponse(['results' => []], 200, ['Cache-Control' => 'private, no-store']);
        }
        $context = $this->contexts->resolve($request);
        $storeId = $context->storeId;
        $canEdit = $this->authorization->isGranted($user, AdminPermissionCatalog::CATALOG_MANAGE, $storeId);
        $scope = ['store_id' => $storeId, 'market_id' => $context->marketId, 'locale' => $context->locale, 'currency' => $context->currency];
        $like = '%' . addcslashes($query, '\\%_') . '%';
        $results = [];
        $personalData = $this->authorization->isGranted($user, AdminPermissionCatalog::PERSONAL_DATA_VIEW, $storeId);
        try {
            if ($this->authorization->isGranted($user, AdminPermissionCatalog::CATALOG_VIEW, $storeId)) {
                // Exact SKU / barcode / MPN lookups use indexed variant columns. Only fall back to substring matching when no exact result exists.
                $rows = $this->db->fetchAllAssociative(
                    "SELECT p.public_id,t.name,MIN(v.sku) AS sku
                     FROM mc_product_variant v
                     JOIN mc_product p ON p.id=v.product_id
                     JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=?
                     JOIN mc_product_translation t ON t.product_id=p.id AND t.store_id=sp.store_id AND t.locale=?
                     WHERE v.sku=? OR v.gtin=? OR v.mpn=?
                     GROUP BY p.id,p.public_id,t.name ORDER BY p.id DESC LIMIT " . self::LIMIT,
                    [$storeId, $context->locale, $query, $query, $query],
                );
                if ($rows === []) {
                    $rows = $this->db->fetchAllAssociative(
                        "SELECT p.public_id,t.name,(SELECT v.sku FROM mc_product_variant v WHERE v.product_id=p.id ORDER BY v.sort_order,v.id LIMIT 1) sku
                         FROM mc_product p JOIN mc_store_product sp ON sp.product_id=p.id AND sp.store_id=?
                         JOIN mc_product_translation t ON t.product_id=p.id AND t.store_id=sp.store_id AND t.locale=?
                         WHERE t.name LIKE ? OR EXISTS (SELECT 1 FROM mc_product_variant v WHERE v.product_id=p.id AND (v.sku LIKE ? OR v.gtin LIKE ? OR v.mpn LIKE ?))
                         ORDER BY p.id DESC LIMIT " . self::LIMIT,
                        [$storeId, $context->locale, $like, $like, $like, $like],
                    );
                }
                foreach ($rows as $row) {
                    $href = $canEdit
                        ? '/admin/catalog/products/' . Uuid::fromBinary((string) $row['public_id'])->toRfc4122() . '/edit'
                        : '/admin/catalog/products?search=' . rawurlencode((string) $row['name']);
                    $results[] = ['type' => 'product', 'label' => (string) $row['name'], 'detail' => (string) ($row['sku'] ?? ''), 'href' => $href];
                }
                $categories = $this->db->fetchAllAssociative(
                    "SELECT c.public_id,ct.name FROM mc_category c
                     JOIN mc_store_category sc ON sc.category_id=c.id AND sc.store_id=?
                     JOIN mc_category_translation ct ON ct.category_id=c.id AND ct.store_id=sc.store_id AND ct.locale=?
                     WHERE ct.name LIKE ? ORDER BY c.sort_order,c.id LIMIT " . self::LIMIT,
                    [$storeId, $context->locale, $like],
                );
                foreach ($categories as $row) {
                    $href = $canEdit
                        ? '/admin/catalog/categories/' . Uuid::fromBinary((string) $row['public_id'])->toRfc4122() . '/edit'
                        : '/admin/catalog/categories?search=' . rawurlencode((string) $row['name']);
                    $results[] = ['type' => 'category', 'type_label' => \Commerce\Core\I18n\CanonicalUiText::get('admin.catalog.categories.katehoriia'), 'label' => (string) $row['name'], 'detail' => '', 'href' => $href];
                }
            }
            if ($this->authorization->isGranted($user, AdminPermissionCatalog::ORDERS_VIEW, $storeId)) {
                $rows = $personalData
                    ? $this->db->fetchAllAssociative(
                        'SELECT public_id,order_number,customer_name,customer_email FROM mc_sales_order WHERE store_id=? AND (order_number LIKE ? OR customer_email LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?) ORDER BY id DESC LIMIT ' . self::LIMIT,
                        [$storeId, $like, $like, $like, $like],
                    )
                    : $this->db->fetchAllAssociative(
                        'SELECT public_id,order_number FROM mc_sales_order WHERE store_id=? AND order_number LIKE ? ORDER BY id DESC LIMIT ' . self::LIMIT,
                        [$storeId, $like],
                    );
                foreach ($rows as $row) {
                    $detail = $personalData ? trim((string) $row['customer_name'] . ' ' . (string) $row['customer_email']) : '';
                    $results[] = ['type' => 'order', 'label' => (string) $row['order_number'], 'detail' => $detail, 'href' => '/admin/orders/' . Uuid::fromBinary((string) $row['public_id'])->toRfc4122()];
                }
            }
            if ($personalData && $this->authorization->isGranted($user, AdminPermissionCatalog::CUSTOMERS_VIEW, $storeId)) {
                $rows = $this->db->fetchAllAssociative(
                    "SELECT display_name,email FROM mc_customer WHERE status<>'deleted' AND EXISTS (SELECT 1 FROM mc_store_customer sc WHERE sc.customer_id=mc_customer.id AND sc.store_id=?) AND (email LIKE ? OR display_name LIKE ? OR phone_e164 LIKE ?) ORDER BY id DESC LIMIT " . self::LIMIT,
                    [$storeId, $like, $like, $like],
                );
                foreach ($rows as $row) {
                    $results[] = ['type' => 'customer', 'label' => (string) ($row['display_name'] ?: $row['email']), 'detail' => (string) $row['email'], 'href' => '/admin/commerce/customers?search=' . rawurlencode((string) $row['email'])];
                }
            }
        } catch (\Throwable) {
            // a search box must never throw at the merchant
        }

        // A result always opens in the store/market/language in which it was found, even after another tab changes context.
        foreach ($results as &$result) {
            $result['href'] .= (str_contains($result['href'], '?') ? '&' : '?') . http_build_query($scope, '', '&', PHP_QUERY_RFC3986);
        }
        unset($result);
        return new JsonResponse(['results' => $results], 200, ['Cache-Control' => 'private, no-store']);
    }
}
