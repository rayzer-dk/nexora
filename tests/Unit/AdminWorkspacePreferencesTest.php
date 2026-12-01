<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit;

use Commerce\Modules\Admin\Application\AdminWorkspacePreferences;
use PHPUnit\Framework\TestCase;

final class AdminWorkspacePreferencesTest extends TestCase
{
    private const TABLE = 'table.0123456789abcdef';

    public function testNavigationAcceptsOnlyDistinctKnownGroups(): void
    {
        self::assertSame(['sales', 'catalog'], AdminWorkspacePreferences::normalize('navigation', ['sales', 'catalog']));
        self::assertNull(AdminWorkspacePreferences::normalize('navigation', ['catalog', 'catalog']));
        self::assertNull(AdminWorkspacePreferences::normalize('navigation', ['catalog', 'unrecognized']));
        self::assertNull(AdminWorkspacePreferences::normalize('navigation', ['group' => 'catalog']));
    }

    public function testTableLayoutIsACompleteBoundedPermutation(): void
    {
        $valid = ['order' => [2, 0, 1], 'widths' => [52, 180, 1200]];
        self::assertSame($valid, AdminWorkspacePreferences::normalize(self::TABLE, $valid));
        self::assertSame($valid + ['pinFirst' => true], AdminWorkspacePreferences::normalize(self::TABLE, $valid + ['pinFirst' => true]));
        self::assertSame($valid + ['pinFirst' => false], AdminWorkspacePreferences::normalize(self::TABLE, $valid + ['pinFirst' => false]));
        self::assertNull(AdminWorkspacePreferences::normalize(self::TABLE, $valid + ['pinFirst' => 'true']));
        foreach ([
            ['order' => [0, 0], 'widths' => [100, 100]],
            ['order' => [0, 2], 'widths' => [100, 100]],
            ['order' => ['0', 1], 'widths' => [100, 100]],
            ['order' => [0, 1], 'widths' => [51, 100]],
            ['order' => [0, 1], 'widths' => [100, 1201]],
            ['order' => [0, 1], 'widths' => [100, '100']],
            ['order' => [0, 1], 'widths' => [100]],
            ['order' => range(0, 40), 'widths' => array_fill(0, 41, 100)],
        ] as $invalid) {
            self::assertNull(AdminWorkspacePreferences::normalize(self::TABLE, $invalid));
        }
    }

    public function testOnlyTechnicalKeysAreAccepted(): void
    {
        self::assertTrue(AdminWorkspacePreferences::validName('navigation'));
        self::assertTrue(AdminWorkspacePreferences::validName(self::TABLE));
        self::assertFalse(AdminWorkspacePreferences::validName('table.customer@example.test'));
        self::assertFalse(AdminWorkspacePreferences::validName('admin.quicklinks.1'));
        self::assertFalse(AdminWorkspacePreferences::validName('table.'));
    }
}
