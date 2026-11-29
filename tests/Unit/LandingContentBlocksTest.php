<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Core\I18n\StorefrontUiTranslator;
use Commerce\Modules\Storefront\Application\LandingContent;
use Commerce\Modules\Storefront\Application\LandingPageStore;
use Commerce\Tests\Unit\Support\ArraySystemSettingStore;
use PHPUnit\Framework\TestCase;

final class LandingContentBlocksTest extends TestCase
{
    public function testIndependentRepeatableBlocksAreSanitizedAndKeepOrder(): void
    {
        $landing = new LandingContent(new ArraySystemSettingStore(), new StorefrontUiTranslator(dirname(__DIR__, 2)));
        $one = 'block-aaaaaaaaaaaaaaaa';
        $two = 'block-bbbbbbbbbbbbbbbb';
        $raw = [
            $one => ['type' => 'cards', 'title' => 'First', 'items' => [['title' => '<b>Card</b>', 'url' => 'javascript:alert(1)']]],
            $two => ['type' => 'split', 'title' => 'Second', 'image' => '//bad.example/image', 'url' => '#contact'],
            'block-invalid' => ['type' => 'text', 'title' => 'Rejected'],
        ];
        $clean = $landing->clean('uk-UA', [
            'blocks_json' => json_encode($raw, JSON_THROW_ON_ERROR),
            'sections' => [$two, $one, $two, 'block-invalid', 'hero'],
            'section_visible' => [$one => 1, $two => 1, 'hero' => 1],
        ]);
        self::assertSame([$one, $two], array_keys($clean['blocks']));
        self::assertSame([$two, $one, 'hero'], array_column(array_slice($clean['sections'], 0, 3), 'key'));
        self::assertSame('Card', $clean['blocks'][$one]['items'][0]['title']);
        self::assertSame('', $clean['blocks'][$one]['items'][0]['url']);
        self::assertSame('', $clean['blocks'][$two]['image']);
        $rendered = $landing->fromSaved('uk-UA', $clean);
        self::assertSame('First', $rendered['blocks'][$one]['title']);
        self::assertSame('Second', $rendered['blocks'][$two]['title']);
        self::assertTrue($rendered['sections'][0]['show']);
        self::assertSame([], $landing->forLocale('uk-UA')['blocks']);
    }

    public function testSlugRulesPreventPathAndKeyInjection(): void
    {
        self::assertTrue(LandingPageStore::validSlug('summer-2027'));
        foreach (['', '../admin', 'a/b', 'a%2fb', 'a--b', 'A', 'a_b', str_repeat('a', 81)] as $bad) {
            self::assertFalse(LandingPageStore::validSlug($bad));
        }
    }
}
