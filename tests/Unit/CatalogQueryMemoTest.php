<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\Storefront\Infrastructure\CatalogQueryMemo;
use Commerce\Modules\Storefront\Infrastructure\StorefrontCacheVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CatalogQueryMemoTest extends TestCase
{
    public function testQueryParametersAndCatalogGenerationIsolateCachedResults(): void
    {
        $cache = new ArrayAdapter();
        $version = new StorefrontCacheVersion($cache);
        $memo = new CatalogQueryMemo($cache, $version);
        $calls = 0;
        $load = static function () use (&$calls): int { return ++$calls; };
        self::assertSame(1, $memo->remember('count', [1, 'uk-UA', 'UAH'], $load));
        self::assertSame(1, $memo->remember('count', [1, 'uk-UA', 'UAH'], $load));
        self::assertSame(2, $memo->remember('count', [2, 'uk-UA', 'UAH'], $load));
        self::assertSame(3, $memo->remember('count', [1, 'en-US', 'UAH'], $load));
        self::assertSame([9, 7], $memo->remember('page', [1, 'uk-UA', 'UAH'], static fn (): array => [9, 7]));
        self::assertSame([9, 7], $memo->remember('page', [1, 'uk-UA', 'UAH'], static fn (): array => [8]));
        $version->bump();
        self::assertSame(4, $memo->remember('count', [1, 'uk-UA', 'UAH'], $load));
        self::assertSame([8], $memo->remember('page', [1, 'uk-UA', 'UAH'], static fn (): array => [8]));
    }
}
