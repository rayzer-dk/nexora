<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Infrastructure;

use Commerce\Modules\Seo\Application\SeoRouteResolver;
use Commerce\Modules\Seo\Domain\SeoEntityType;
use Commerce\Modules\Seo\Domain\SeoRoute;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Resolves valid category aliases and builds one canonical path from a product's primary category.
 */
final class CategoryProductPath
{
    public function __construct(private readonly Connection $db, private readonly SeoRouteResolver $resolver, private readonly CategoryTreeIndex $tree)
    {
    }

    /** @var array<string,array<int,array{parent:?int,path:string}>> */
    private array $categoryRoutes = [];

    /**
     * Map product IDs to the category prefix in this locale. Batched queries keep catalog pages and sitemaps
     * free of per-product SQL queries. An incomplete or inactive category chain falls back to the flat address.
     * @param list<int> $ids
     * @return array<int,string>
     */
    public function primaryPrefixes(int $storeId, string $locale, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $key = $storeId . ':' . $locale;
        if (!isset($this->categoryRoutes[$key])) {
            $this->categoryRoutes[$key] = [];
            foreach ($this->db->fetchAllAssociative("SELECT c.id,c.parent_id,sr.path FROM mc_category c JOIN mc_store_category sc ON sc.category_id=c.id AND sc.store_id=? AND sc.status='active' JOIN mc_seo_route sr ON sr.store_id=sc.store_id AND sr.locale=? AND sr.entity_type='category' AND sr.entity_public_id=c.public_id WHERE c.status='active'", [$storeId, $locale]) as $row) {
                $this->categoryRoutes[$key][(int) $row['id']] = ['parent' => $row['parent_id'] === null ? null : (int) $row['parent_id'], 'path' => trim((string) $row['path'], '/')];
            }
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', $chunk);
            $rows = $this->db->fetchAllAssociative("SELECT pc.product_id,pc.category_id FROM mc_product_category pc JOIN mc_store_product sp ON sp.product_id=pc.product_id AND sp.store_id=? WHERE pc.is_primary=1 AND pc.product_id IN ($in) ORDER BY pc.product_id,pc.sort_order,pc.category_id", [$storeId]);
            foreach ($rows as $row) {
                $id = (int) $row['product_id'];
                if (isset($out[$id])) {
                    continue;
                }
                $parts = [];
                $seen = [];
                $category = (int) $row['category_id'];
                while ($category !== null && count($parts) < 12 && !isset($seen[$category])) {
                    $seen[$category] = true;
                    $item = $this->categoryRoutes[$key][$category] ?? null;
                    if ($item === null || $item['path'] === '' || str_contains($item['path'], '/')) {
                        break;
                    }
                    $parts[] = $item['path'];
                    $category = $item['parent'];
                }
                if ($category === null && $parts !== []) {
                    $out[$id] = '/' . implode('/', array_reverse($parts));
                }
            }
        }
        return $out;
    }

    public function canonicalPath(int $storeId, string $locale, int $productId, string $flatPath): string
    {
        $prefix = $this->primaryPrefixes($storeId, $locale, [$productId])[$productId] ?? '';
        return $prefix . '/' . ltrim($flatPath, '/');
    }

    /** The product route a "category/…/product" path points to, or null when it is not such a path. */
    public function productRoute(int $storeId, string $locale, string $path): ?SeoRoute
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn (string $part): bool => $part !== ''));
        if (count($segments) < 2 || count($segments) > 13) {
            return null;
        }
        $productSlug = (string) array_pop($segments);
        $resolved = $this->resolver->resolve($storeId, $locale, $productSlug);
        $route = $resolved->route;
        if ($route === null || $resolved->isRedirect() || $route->entityType !== SeoEntityType::Product) {
            return null;
        }
        $previous = null;
        foreach ($segments as $slug) {
            $category = $this->resolver->resolve($storeId, $locale, $slug);
            if ($category->route === null || $category->isRedirect() || $category->route->entityType !== SeoEntityType::Category) {
                return null;
            }
            $row = $this->db->fetchAssociative('SELECT id,parent_id FROM mc_category WHERE public_id=?', [Uuid::fromString($category->route->entityPublicId)->toBinary()]);
            if (!is_array($row)) {
                return null;
            }
            $parent = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
            if ($parent !== $previous) {
                return null;
            }
            $previous = (int) $row['id'];
        }
        if ($previous === null) {
            return null;
        }
        $own = array_map('intval', $this->db->fetchFirstColumn(
            'SELECT pc.category_id FROM mc_product_category pc JOIN mc_product p ON p.id=pc.product_id WHERE p.public_id=?',
            [Uuid::fromString($route->entityPublicId)->toBinary()],
        ));
        foreach ($own as $categoryId) {
            if ($categoryId === $previous || in_array($previous, $this->tree->ancestors($categoryId, $storeId), true)) {
                return $route;
            }
        }

        return null;
    }
}
