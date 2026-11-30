<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit\Forum;

use Commerce\Modules\Forum\Application\ForumTaxonomy;
use PHPUnit\Framework\TestCase;

final class ForumTaxonomyTest extends TestCase
{
    public function testTagsAreNormalizedDeduplicatedAndBounded(): void
    {
        self::assertSame(['php', 'інтернет-магазин', 'opencart', 'test', 'fifth'], ForumTaxonomy::tags('PHP, Інтернет магазин, php, OpenCart, <script>, test, fifth, sixth'));
        self::assertSame([], ForumTaxonomy::tags('<script>, a/b, a--b, ' . str_repeat('a', 41)));
    }

    public function testAppearanceUsesAllowLists(): void
    {
        self::assertSame('default', ForumTaxonomy::color('red;display:none'));
        self::assertSame('messages-square', ForumTaxonomy::icon('<svg>'));
        self::assertSame('teal', ForumTaxonomy::color('teal'));
        self::assertSame('book-open', ForumTaxonomy::icon('book-open'));
    }
}
