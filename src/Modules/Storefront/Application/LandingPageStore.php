<?php

declare(strict_types=1);

namespace Commerce\Modules\Storefront\Application;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** Independent landing pages live in one atomic record per store and slug. The legacy home landing remains untouched. */
final readonly class LandingPageStore
{
    public function __construct(private Connection $db)
    {
    }

    public static function validSlug(string $slug): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) === 1 && strlen($slug) <= 80;
    }

    private function prefix(int $storeId): string
    {
        return 'landing.page.' . $storeId . '.';
    }

    private function key(int $storeId, string $slug): string
    {
        if (!self::validSlug($slug) || $storeId < 1) {
            throw new \InvalidArgumentException(\Commerce\Core\I18n\CanonicalUiText::get('runtime.error.landing.invalid_key'));
        }

        return $this->prefix($storeId) . $slug;
    }

    /** @return array<string,mixed>|null */
    private function decode(mixed $json): ?array
    {
        if (!is_string($json)) {
            return null;
        }
        $data = json_decode($json, true, 32);
        return is_array($data) ? $data : null;
    }

    /** @return array<string,mixed>|null */
    public function get(int $storeId, string $slug): ?array
    {
        if (!self::validSlug($slug)) {
            return null;
        }
        return $this->decode($this->db->fetchOne('SELECT setting_value FROM mc_system_setting WHERE setting_key=?', [$this->key($storeId, $slug)]));
    }

    /** @return list<array{slug:string,name:string}> */
    public function list(int $storeId): array
    {
        $prefix = $this->prefix($storeId);
        $rows = $this->db->fetchAllAssociative('SELECT setting_key, setting_value FROM mc_system_setting WHERE setting_key LIKE ? ORDER BY setting_key', [$prefix . '%']);
        $pages = [];
        foreach ($rows as $row) {
            $data = $this->decode($row['setting_value']);
            $slug = substr((string) $row['setting_key'], strlen($prefix));
            if ($data !== null && self::validSlug($slug)) {
                $pages[] = ['slug' => $slug, 'name' => (string) ($data['name'] ?? $slug)];
            }
        }
        return $pages;
    }

    /** @return list<array{slug:string,lastmod:string}> */
    public function indexable(int $storeId, string $locale): array
    {
        $prefix = $this->prefix($storeId);
        $rows = $this->db->fetchAllAssociative('SELECT setting_key,setting_value,updated_at FROM mc_system_setting WHERE setting_key LIKE ? ORDER BY setting_key', [$prefix . '%']);
        $out = [];
        foreach ($rows as $row) {
            $data = $this->decode($row['setting_value']);
            $variant = $data['locales'][$locale] ?? null;
            $slug = substr((string) $row['setting_key'], strlen($prefix));
            if (self::validSlug($slug) && is_array($variant) && !empty($variant['published']) && !empty($variant['seo']['index'])) {
                $out[] = ['slug' => $slug, 'lastmod' => (string) $row['updated_at']];
            }
        }
        return $out;
    }

    public function create(int $storeId, string $slug, string $name): bool
    {
        if (!self::validSlug($slug)) {
            return false;
        }
        $name = trim(mb_substr(strip_tags($name), 0, 120));
        try {
            $this->db->executeStatement('INSERT INTO mc_system_setting (setting_key,setting_value,updated_at) VALUES (?,?,UTC_TIMESTAMP(6))', [
                $this->key($storeId, $slug),
                json_encode(['name' => $name !== '' ? $name : $slug, 'locales' => []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $content
     * @param array<string,mixed> $seo */
    public function save(int $storeId, string $slug, string $locale, array $content, array $seo, bool $published): bool
    {
        if (!in_array($locale, LandingContent::LOCALES, true) || !self::validSlug($slug)) {
            return false;
        }
        $key = $this->key($storeId, $slug);
        return $this->db->transactional(function () use ($key, $locale, $content, $seo, $published): bool {
            $data = $this->decode($this->db->fetchOne('SELECT setting_value FROM mc_system_setting WHERE setting_key=? FOR UPDATE', [$key]));
            if ($data === null) {
                return false;
            }
            $text = static fn (mixed $v, int $max): string => is_string($v) ? trim(mb_substr(strip_tags($v), 0, $max)) : '';
            $data['locales'][$locale] = [
                'content' => $content,
                'seo' => ['title' => $text($seo['title'] ?? '', 200), 'description' => $text($seo['description'] ?? '', 320), 'index' => !empty($seo['index'])],
                'published' => $published,
            ];
            $this->db->executeStatement('UPDATE mc_system_setting SET setting_value=?,updated_at=UTC_TIMESTAMP(6) WHERE setting_key=?', [
                json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $key,
            ]);
            return true;
        });
    }
}
