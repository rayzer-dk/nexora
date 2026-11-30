<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Infrastructure;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Memoizes only catalog counts and ordered page IDs, never product card data. */
final readonly class CatalogQueryMemo
{
    private const TTL_SECONDS = 120;

    public function __construct(private CacheInterface $cache, private StorefrontCacheVersion $version)
    {
    }

    /**
     * @template T of int|list<int>
     * @param array<mixed> $params
     * @param callable(): T $load
     * @return T
     */
    public function remember(string $sql, array $params, callable $load): int|array
    {
        $key = 'storefront.catalog-query.' . hash('sha256', serialize([$this->version->current(), $sql, $params]));
        return $this->cache->get($key, static function (ItemInterface $item) use ($load) {
            $result = $load();
            $item->expiresAfter(self::TTL_SECONDS);
            return $result;
        }, 0.0);
    }
}
