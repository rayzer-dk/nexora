<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\ImportExport\Application\StructuredCatalogReader;
use Commerce\Modules\ImportExport\Application\SpreadsheetReader;
use PHPUnit\Framework\TestCase;

final class StructuredCatalogReaderTest extends TestCase
{
    public function testJsonAndYmlUseIdenticalCsvPipeline(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'feed-');
        $target = tempnam(sys_get_temp_dir(), 'csv-');
        try {
            file_put_contents($source, '{"products":[{"sku":"001","name":"First","price":"10.50"},{"sku":"002","name":"Second","price":"20","translations":{"uk-UA":{"name":"Other"}}}]}');
            StructuredCatalogReader::toCsv($source, 'json', $target);
            $rows = SpreadsheetReader::readCsv($target, 10);
            self::assertSame(['sku','name','price','name[uk-UA]'], $rows[0]);
            self::assertSame(['001','First','10.50',''], $rows[1]);
            self::assertSame('Other', $rows[2][3]);
            file_put_contents($source, '<yml_catalog><shop><offers><offer id="01"><vendorCode>A1</vendorCode><name>Product</name><price>20</price></offer></offers></shop></yml_catalog>');
            StructuredCatalogReader::toCsv($source, 'yml', $target);
            self::assertSame(['id','vendorCode','name','price'], SpreadsheetReader::readCsv($target, 10)[0]);
            self::assertSame(['01','A1','Product','20'], SpreadsheetReader::readCsv($target, 10)[1]);
        } finally {
            unlink($source);
            unlink($target);
        }
    }

    public function testXmlRejectsExternalEntityDeclarations(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'feed-');
        $target = tempnam(sys_get_temp_dir(), 'csv-');
        try {
            file_put_contents($source, '<!DOCTYPE items [<!ENTITY secret SYSTEM "file:///etc/passwd">]><items><item><name>&secret;</name></item></items>');
            $this->expectException(\DomainException::class);
            StructuredCatalogReader::toCsv($source, 'xml', $target);
        } finally {
            unlink($source);
            unlink($target);
        }
    }
}
