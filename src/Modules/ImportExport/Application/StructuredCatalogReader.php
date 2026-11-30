<?php

declare(strict_types=1);

namespace Commerce\Modules\ImportExport\Application;

use Commerce\Core\I18n\CanonicalUiText;

/** Converts flat JSON and XML product records to the same indexed CSV pipeline. */
final class StructuredCatalogReader
{
    private const MAX_ROWS = 500000;
    private const MAX_COLUMNS = 512;
    private const MAX_BYTES = 268435456;

    private static function invalid(): \DomainException
    {
        return new \DomainException(CanonicalUiText::get('import.universal.error.structured'));
    }

    public static function toCsv(string $source, string $format, string $target): void
    {
        $headers = [];
        $spool = tmpfile();
        if ($spool === false) throw self::invalid();
        $count = 0;
        try {
            $records = $format === 'json' ? self::json($source) : self::xml($source);
            foreach ($records as $record) {
                if (++$count > self::MAX_ROWS) throw self::invalid();
                foreach ($record as $key => $value) $headers[$key] = true;
                if (count($headers) > self::MAX_COLUMNS) throw self::invalid();
                $line = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
                if (fwrite($spool, $line) !== strlen($line) || ftell($spool) > self::MAX_BYTES) throw self::invalid();
            }
            if ($count === 0 || $headers === []) throw self::invalid();
            $columns = array_keys($headers);
            rewind($spool);
            $out = fopen($target, 'wb');
            if ($out === false) throw self::invalid();
            try {
                if (fputcsv($out, $columns, ',', '"', '') === false) throw self::invalid();
                while (($line = fgets($spool)) !== false) {
                    $record = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
                    $row = array_map(static fn($key): string => (string)($record[$key] ?? ''), $columns);
                    if (fputcsv($out, $row, ',', '"', '') === false || ftell($out) > self::MAX_BYTES) throw self::invalid();
                }
            } finally {
                fclose($out);
            }
        } finally {
            fclose($spool);
        }
    }

    /** @return \Generator<int,array<string,string>> */
    private static function json(string $path): \Generator
    {
        if (filesize($path) > 20971520) throw self::invalid();
        $raw = file_get_contents($path);
        if ($raw === false) throw self::invalid();
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!is_array($data)) throw self::invalid();
        $items = $data['products'] ?? $data['items'] ?? $data;
        if (!is_array($items) || !array_is_list($items)) throw self::invalid();
        foreach ($items as $item) {
            if (!is_array($item) || array_is_list($item)) throw self::invalid();
            $record = [];
            foreach ($item as $key => $value) {
                if (is_string($key) && (is_scalar($value) || $value === null)) $record[$key] = is_bool($value) ? ($value ? '1' : '0') : (string)$value;
                if ($key === 'translations' && is_array($value)) {
                    foreach ($value as $locale => $fields) {
                        if (!is_array($fields) || preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/D', (string)$locale) !== 1) continue;
                        foreach (['name','slug','short_description','description','meta_title','meta_description'] as $field) {
                            if (isset($fields[$field]) && is_scalar($fields[$field])) $record[$field.'['.$locale.']'] = (string)$fields[$field];
                        }
                    }
                }
            }
            if ($record === []) throw self::invalid();
            yield $record;
        }
    }

    /** @return \Generator<int,array<string,string>> */
    private static function xml(string $path): \Generator
    {
        $reader = new \XMLReader();
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$reader->open($path, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOCDATA)) throw self::invalid();
            $reader->setParserProperty(\XMLReader::LOADDTD, false);
            $reader->setParserProperty(\XMLReader::SUBST_ENTITIES, false);
            while ($reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) throw self::invalid();
                if ($reader->nodeType !== \XMLReader::ELEMENT || !in_array($reader->localName, ['offer','item','product'], true)) continue;
                $outer = $reader->readOuterXml();
                if ($outer === '' || strlen($outer) > 2097152) throw self::invalid();
                $doc = new \DOMDocument();
                if (!$doc->loadXML($outer, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOCDATA) || $doc->doctype !== null || $doc->documentElement === null) throw self::invalid();
                $root = $doc->documentElement;
                $record = [];
                foreach ($root->attributes as $attr) $record[$attr->localName] = $attr->value;
                foreach ($root->childNodes as $child) {
                    if (!$child instanceof \DOMElement) continue;
                    $key = $child->localName;
                    if (!isset($record[$key])) $record[$key] = $child->textContent;
                }
                if ($record === []) throw self::invalid();
                yield $record;
            }
            if (libxml_get_last_error() !== false) throw self::invalid();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
