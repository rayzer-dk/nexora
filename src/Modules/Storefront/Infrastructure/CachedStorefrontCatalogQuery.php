<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Infrastructure;

use Commerce\Modules\Storefront\Domain\ProductCatalogFilter;
use Commerce\Modules\Storefront\Domain\StorefrontContext;
use Commerce\Modules\Storefront\Projection\StorefrontFacetProjectionStore;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class CachedStorefrontCatalogQuery
{
    public function __construct(
        private DbalStorefrontCatalogQuery $inner,
        private CacheInterface $cache,
        private StorefrontFacetProjectionStore $facetProjection,
        private StorefrontCacheVersion $version,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function topCategories(StorefrontContext $context, int $limit = 24, string $order = 'manual'): array
    {
        $limit = min(60, max(1, $limit));
        $order = in_array($order, ['manual', 'name', 'popular', 'newest'], true) ? $order : 'manual';
        return $this->cache->get($this->key('top-categories', $context, [$limit, $order]), function (ItemInterface $item) use ($context, $limit, $order): array {
            $item->expiresAfter(300);
            return $this->inner->topCategories($context, $limit, $order);
        });
    }

    /** @return list<array<string,mixed>> */
    public function childCategories(StorefrontContext $context, int $parentId, int $limit = 60, string $order = 'manual'): array
    {
        $limit = min(100, max(1, $limit));
        $order = in_array($order, ['manual', 'name', 'popular', 'newest'], true) ? $order : 'manual';
        return $this->cache->get($this->key('child-categories', $context, [$parentId, $limit, $order]), function (ItemInterface $item) use ($context, $parentId, $limit, $order): array {
            $item->expiresAfter(300);
            return $this->inner->childCategories($context, $parentId, $limit, $order);
        });
    }

    /** @return list<array{name:string,url:string}> */
    public function categoryTrail(StorefrontContext $context, int $categoryId): array
    {
        return $this->cache->get($this->key('category-trail', $context, [$categoryId]), function (ItemInterface $item) use ($context, $categoryId): array {
            $item->expiresAfter(300);
            return $this->inner->categoryTrail($context, $categoryId);
        });
    }

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function products(
        StorefrontContext $context,
        ?int $categoryId = null,
        int $page = 1,
        int $limit = 24,
        ?string $search = null,
        ?ProductCatalogFilter $filter = null,
    ): array {
        $page = max(1, $page);
        $limit = min(60, max(1, $limit));
        $filter ??= new ProductCatalogFilter(search: trim((string) $search));
        $payload = [
            'category' => $categoryId,
            'page' => $page,
            'limit' => $limit,
            'search' => $filter->search,
            'brand' => $filter->cacheBrandIds(),
            'stock' => $filter->inStockOnly,
            'min' => $filter->minPriceMinor,
            'max' => $filter->maxPriceMinor,
            'sort' => $filter->sort,
            'attrs' => $filter->cacheAttributeFilters(),
            'rating' => $filter->minRating,
        ];

        return $this->cache->get($this->key('products', $context, $payload), function (ItemInterface $item) use ($context, $categoryId, $page, $limit, $filter): array {
            // Short TTL deliberately bounds display staleness. Cart and checkout always revalidate live stock and price.
            $result = $this->inner->products($context, $categoryId, $page, $limit, null, $filter);
            $item->expiresAfter(8);
            return $result;
        }, 0.0);
    }

    /** Homepage lists have no pager: do not count the entire catalog for each block.
     * @return list<array<string,mixed>>
     */
    public function homeProducts(StorefrontContext $context, int $limit, ?ProductCatalogFilter $filter = null): array
    {
        $limit = min(24, max(1, $limit));
        $filter ??= new ProductCatalogFilter();
        return $this->cache->get($this->key('home-products', $context, [$limit, $filter]), function (ItemInterface $item) use ($context, $limit, $filter): array {
            $result = $this->inner->products($context, null, 1, $limit, null, $filter, false)['items'];
            $item->expiresAfter(8);
            return $result;
        }, 0.0);
    }

    /** Search suggestions need six cards, not a full count of matching products.
     * @return list<array<string,mixed>>
     */
    public function suggestProducts(StorefrontContext $context, string $search): array
    {
        $filter = new ProductCatalogFilter(search: trim($search));
        return $this->cache->get($this->key('suggest-products', $context, [$filter->search]), function (ItemInterface $item) use ($context, $filter): array {
            $result = $this->inner->products($context, null, 1, 6, null, $filter, false)['items'];
            $item->expiresAfter(8);
            return $result;
        }, 0.0);
    }

    /** @return array{items:list<array<string,mixed>>,next_cursor:?int} */
    public function productsByCursor(StorefrontContext $context, ?int $categoryId = null, ?int $afterProductId = null, int $limit = 24): array
    {
        return $this->inner->productsByCursor($context, $categoryId, $afterProductId, $limit);
    }

    /** @return array{brands:list<array{id:int,name:string,count:int}>,price_min_minor:?int,price_max_minor:?int,attributes:list<array{code:string,name:string,data_type:string,unit_label:?string,values:list<array{token:string,label:string,count:int}>}>} */
    public function catalogFacets(StorefrontContext $context, ?int $categoryId = null): array
    {
        // The precomputed projection itself is a database read. Cache both paths,
        // without extending the lifetime of a projection beyond its own expiry.
        return $this->cache->get($this->key('facets', $context, [$categoryId]), function (ItemInterface $item) use ($context, $categoryId): array {
            $precomputed = $this->facetProjection->getEntry($context, $categoryId);
            if ($precomputed !== null) {
                $item->expiresAfter(min(60, $precomputed['ttl']));
                return $precomputed['payload'];
            }
            // This is filter metadata, not a quoted price or available stock. Keep the
            // live fallback for five minutes (less than the scheduled projection TTL).
            // Catalog changes still invalidate the versioned key; checkout validates live.
            $result = $this->inner->catalogFacets($context, $categoryId);
            $item->expiresAfter(300);
            return $result;
        }, 0.0);
    }

    /** @return array<string,mixed>|null */
    public function categoryByPublicId(StorefrontContext $context, string $publicId): ?array
    {
        return $this->cache->get($this->key('category', $context, [$publicId]), function (ItemInterface $item) use ($context, $publicId): ?array {
            $item->expiresAfter(300);
            return $this->inner->categoryByPublicId($context, $publicId);
        });
    }

    /** @return array<string,mixed>|null */
    public function productByPublicId(StorefrontContext $context, string $publicId, ?string $selectedVariantPublicId = null): ?array
    {
        return $this->cache->get($this->key('product', $context, [$publicId, $selectedVariantPublicId]), function (ItemInterface $item) use ($context, $publicId, $selectedVariantPublicId): ?array {
            $result = $this->inner->productByPublicId($context, $publicId, $selectedVariantPublicId);
            $item->expiresAfter(8);
            return $result;
        }, 0.0);
    }

    /** @param array<mixed> $parts */
    private function key(string $scope, StorefrontContext $context, array $parts): string
    {
        $payload = [
            'scope' => $scope,
            'version' => $this->version->current(),
            'store' => $context->storeId,
            'market' => $context->marketId,
            'locale' => $context->locale,
            'currency' => $context->currency,
            'country' => $context->countryCode,
            'group' => $context->customerGroup . ':' . $context->groupDiscountBps . ':' . ($context->groupSkipsSale ? 1 : 0),
            'parts' => $parts,
        ];
        return 'storefront.' . $scope . '.' . hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
