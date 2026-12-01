<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit\Storefront;

use Commerce\Modules\Storefront\Infrastructure\StorefrontContextResolver;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class StorefrontContextResolverTest extends TestCase
{
    public function testStoreAndMarketAreReadOncePerRequestAndNeverSharedAcrossHosts(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(4))->method('fetchAssociative')->willReturnCallback(static function (string $sql, array $params): array {
            if (str_contains($sql, 'mc_store_domain')) {
                $id = $params[0] === 'second.example.test' ? 2 : 1;
                return ['id' => $id, 'name' => 'Store ' . $id, 'default_locale' => 'uk-UA', 'default_currency' => 'UAH'];
            }
            self::assertStringContainsString('FROM mc_market m', $sql);
            return ['id' => (int) $params[0] * 10, 'default_locale' => 'uk-UA', 'default_currency' => 'UAH', 'country_code' => 'UA'];
        });
        $db->expects(self::never())->method('fetchAllAssociative');
        $resolver = new StorefrontContextResolver($db);
        $first = Request::create('https://first.example.test/catalog');
        self::assertSame(1, $resolver->storeIdForRequest($first));
        self::assertSame(10, $resolver->resolve($first)->marketId);
        self::assertSame(10, $resolver->resolve($first)->marketId);
        $second = Request::create('https://second.example.test/catalog');
        self::assertSame(2, $resolver->resolve($second)->storeId);
        self::assertSame(20, $resolver->resolve($second)->marketId);
    }

    public function testUnmappedHostWithMultipleStoresFailsClosed(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::once())->method('fetchAssociative')->willReturn(false);
        $db->expects(self::once())->method('fetchAllAssociative')->willReturn([['id' => 1], ['id' => 2]]);
        $resolver = new StorefrontContextResolver($db);
        self::assertNull($resolver->storeIdForRequest(Request::create('https://unknown.example.test/')));
    }

    public function testMarketChangeWithinRequestDoesNotReusePreviousMarket(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(3))->method('fetchAssociative')->willReturnCallback(static function (string $sql, array $params): array {
            if (str_contains($sql, 'mc_store_domain')) {
                return ['id' => 1, 'name' => 'Store', 'default_locale' => 'uk-UA', 'default_currency' => 'UAH'];
            }
            return ['id' => ($params[1] ?? '') === 'second' ? 12 : 11, 'default_locale' => 'uk-UA', 'default_currency' => 'UAH', 'country_code' => 'UA'];
        });
        $resolver = new StorefrontContextResolver($db);
        $request = Request::create('https://first.example.test/?market=first');
        self::assertSame(11, $resolver->resolve($request)->marketId);
        $request->query->set('market', 'second');
        self::assertSame(12, $resolver->resolve($request)->marketId);
        self::assertSame(12, $resolver->resolve($request)->marketId);
    }
}
