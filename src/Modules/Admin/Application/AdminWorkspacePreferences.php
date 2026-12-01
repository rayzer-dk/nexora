<?php

declare(strict_types=1);

namespace Commerce\Modules\Admin\Application;

use Doctrine\DBAL\Connection;

/** Bounded, presentation-only preferences. No user supplied account IDs or business data. */
final readonly class AdminWorkspacePreferences
{
    private const LIMIT = 80;
    private const GROUPS = ['catalog', 'sales', 'marketing', 'content', 'system'];

    public function __construct(private Connection $db)
    {
    }

    /** @return array<string,mixed> */
    public function load(int $adminId): array
    {
        try {
            return $this->decode($this->db->fetchOne('SELECT setting_value FROM mc_system_setting WHERE setting_key=?', [$this->key($adminId)]));
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|list<string>|null */
    public static function normalize(string $name, mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        if ($name === 'navigation') {
            if (!array_is_list($value) || count($value) > count(self::GROUPS)) {
                return null;
            }
            $result = [];
            foreach ($value as $group) {
                if (!is_string($group) || !in_array($group, self::GROUPS, true) || in_array($group, $result, true)) {
                    return null;
                }
                $result[] = $group;
            }
            return $result;
        }
        if (preg_match('/^table\.[0-9a-f]{16}$/D', $name) !== 1) {
            return null;
        }
        $order = $value['order'] ?? null;
        $widths = $value['widths'] ?? null;
        if (!is_array($order) || !array_is_list($order) || count($order) < 2 || count($order) > 40 || !is_array($widths) || count($widths) !== count($order)) {
            return null;
        }
        $count = count($order);
        $seen = [];
        foreach ($order as $index) {
            if (!is_int($index) || $index < 0 || $index >= $count || isset($seen[$index])) {
                return null;
            }
            $seen[$index] = true;
        }
        $sizes = [];
        for ($i = 0; $i < $count; ++$i) {
            $width = $widths[$i] ?? null;
            if (!is_int($width) || $width < 52 || $width > 1200) {
                return null;
            }
            $sizes[] = $width;
        }
        $result = ['order' => $order, 'widths' => $sizes];
        if (array_key_exists('pinFirst', $value)) {
            if (!is_bool($value['pinFirst'])) {
                return null;
            }
            $result['pinFirst'] = $value['pinFirst'];
        }
        return $result;
    }

    public static function validName(string $name): bool
    {
        return $name === 'navigation' || preg_match('/^table\.[0-9a-f]{16}$/D', $name) === 1;
    }

    /** Null explicitly resets one preference; invalid non-null values are never stored. */
    public function save(int $adminId, string $name, mixed $value): bool
    {
        $normalized = $value === null ? null : self::normalize($name, $value);
        if (!self::validName($name) || ($value !== null && $normalized === null)) {
            return false;
        }
        $key = $this->key($adminId);
        return $this->db->transactional(function (Connection $db) use ($key, $name, $normalized): bool {
            $db->executeStatement(
                'INSERT INTO mc_system_setting (setting_key,setting_value,updated_at) VALUES (?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE setting_key=VALUES(setting_key)',
                [$key, '{}'],
            );
            $data = $this->decode($db->fetchOne('SELECT setting_value FROM mc_system_setting WHERE setting_key=? FOR UPDATE', [$key]));
            unset($data[$name]);
            if ($normalized !== null) {
                $data[$name] = $normalized;
            }
            // Keep the navigation separately from the bounded, least-recently-saved table layouts.
            $navigation = $data['navigation'] ?? null;
            unset($data['navigation']);
            $data = array_slice($data, -self::LIMIT, null, true);
            if ($navigation !== null) {
                $data['navigation'] = $navigation;
            }
            $db->executeStatement('UPDATE mc_system_setting SET setting_value=?,updated_at=UTC_TIMESTAMP(6) WHERE setting_key=?', [
                json_encode($data, JSON_THROW_ON_ERROR), $key,
            ]);
            return true;
        });
    }

    /** @return array<string,mixed> */
    private function decode(mixed $raw): array
    {
        if (!is_string($raw) || strlen($raw) > 100000) {
            return [];
        }
        $data = json_decode($raw, true, 16);
        if (!is_array($data)) {
            return [];
        }
        $result = [];
        foreach ($data as $name => $value) {
            if (is_string($name) && ($normalized = self::normalize($name, $value)) !== null) {
                $result[$name] = $normalized;
            }
        }
        return $result;
    }

    private function key(int $adminId): string
    {
        return 'admin.workspace.' . $adminId;
    }
}
