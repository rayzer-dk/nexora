<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\ImportExport\Application\RemoteCatalogDownload;
use PHPUnit\Framework\TestCase;

final class RemoteCatalogDownloadTest extends TestCase
{
    public function testPublicIpCanBePinnedWithoutDns(): void
    {
        self::assertSame(['host'=>'1.1.1.1','ip'=>'1.1.1.1'], RemoteCatalogDownload::publicTarget('https://1.1.1.1/catalog.xml'));
    }

    public function testPrivateAndNonHttpsTargetsAreRejected(): void
    {
        foreach (['http://1.1.1.1/feed','https://127.0.0.1/feed','https://169.254.169.254/feed','https://100.64.0.1/feed','https://1.1.1.1:8443/feed','https://user:pass@1.1.1.1/feed'] as $url) {
            try {
                RemoteCatalogDownload::publicTarget($url);
                self::fail('Unsafe target accepted');
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
    }
}
