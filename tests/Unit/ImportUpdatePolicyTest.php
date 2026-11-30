<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\ImportExport\Application\UniversalCatalogImportService;
use PHPUnit\Framework\TestCase;

final class ImportUpdatePolicyTest extends TestCase
{
    public function testOnlyWhitelistedFieldsCanBeUpdated(): void
    {
        self::assertNull(UniversalCatalogImportService::updateFields('all', []));
        self::assertSame([], UniversalCatalogImportService::updateFields('create_only', ['price']));
        self::assertSame(['price','stock_quantity'], UniversalCatalogImportService::updateFields('selected', ['stock_quantity','price','sku','store_id','unknown']));
        self::assertSame([], UniversalCatalogImportService::updateFields('selected', []));
    }
}
