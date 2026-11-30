<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\ImportExport\Application\SpreadsheetReader;
use PHPUnit\Framework\TestCase;

final class SpreadsheetReaderTest extends TestCase
{
    public function testIndexedCsvWindowsPreserveMultilineFieldsAndBom(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'nx-csv-');
        try {
            $fp = fopen($path, 'wb');
            fwrite($fp, "\xEF\xBB\xBFsku;name\n");
            for ($i = 0; $i < 1203; ++$i) {
                fputcsv($fp, ['SKU-' . $i, "Line one\nLine two " . $i], ';', '"', '');
            }
            fclose($fp);
            $index = SpreadsheetReader::indexCsv($path);
            self::assertSame(['sku', 'name'], $index['headers']);
            self::assertSame(1203, $index['total']);
            self::assertSame(['SKU-999', "Line one\nLine two 999"], SpreadsheetReader::csvWindow($path, $index, 999, 4)[0]);
            self::assertCount(3, SpreadsheetReader::csvWindow($path, $index, 1200, 500));
            self::assertSame([], SpreadsheetReader::csvWindow($path, $index, 1203, 500));
        } finally {
            unlink($path);
        }
    }
}
