<?php

declare(strict_types=1);

namespace Commerce\Modules\Forum\Application;

final class ForumTaxonomy
{
    public const COLORS = ['default', 'blue', 'green', 'violet', 'orange', 'red', 'teal'];
    public const ICONS = ['messages-square', 'folder', 'help-circle', 'book-open', 'megaphone', 'shopping-bag', 'settings', 'lightbulb', 'users', 'globe', 'wrench', 'star'];

    public static function color(string $value): string
    {
        return in_array($value, self::COLORS, true) ? $value : 'default';
    }

    public static function icon(string $value): string
    {
        return in_array($value, self::ICONS, true) ? $value : 'messages-square';
    }

    /** @return list<string> */
    public static function tags(string $input): array
    {
        $out = [];
        foreach (explode(',', mb_substr($input, 0, 500)) as $raw) {
            $tag = mb_strtolower(trim($raw), 'UTF-8');
            $tag = preg_replace('/[\s_]+/u', '-', $tag) ?? '';
            $tag = trim($tag, '-');
            if ($tag === '' || mb_strlen($tag) > 40 || preg_match('/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/uD', $tag) !== 1 || in_array($tag, $out, true)) {
                continue;
            }
            $out[] = $tag;
            if (count($out) === 5) {
                break;
            }
        }
        return $out;
    }
}
