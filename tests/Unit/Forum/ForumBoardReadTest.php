<?php

declare(strict_types=1);

namespace Commerce\Tests\Unit\Forum;

use Commerce\Core\Configuration\SystemSettingStore;
use Commerce\Core\Id\PublicIdFactory;
use Commerce\Modules\Forum\Application\ForumService;
use Commerce\Modules\Forum\Application\ForumSettings;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class ForumBoardReadTest extends TestCase
{
    public function testLatestTopicsUseOneBatchAndPreserveEmptyBoards(): void
    {
        $db = $this->createMock(Connection::class);
        $calls = 0;
        $db->expects(self::exactly(2))->method('fetchAllAssociative')
            ->willReturnCallback(static function (string $sql, array $params) use (&$calls): array {
                self::assertSame([7], $params);
                if (++$calls === 1) {
                    return [['id' => 11], ['id' => 12], ['id' => 13]];
                }
                self::assertStringContainsString("b.store_id=?", $sql);
                self::assertStringContainsString("candidate.status='published'", $sql);
                return [
                    ['board_id' => 13, 'id' => 42, 'title' => 'Latest', 'slug' => 'latest', 'active_at' => '2026-01-01', 'last_author' => 'Member'],
                    ['board_id' => 11, 'id' => 43, 'title' => 'Other', 'slug' => 'other', 'active_at' => '2026-01-02', 'last_author' => null],
                ];
            });
        $db->expects(self::never())->method('fetchAssociative');
        $forum = new ForumService($db, new PublicIdFactory(), new ForumSettings(new SystemSettingStore($db)));
        $rows = $forum->boards(7);
        self::assertSame([11, 12, 13], array_column($rows, 'id'));
        self::assertSame(43, $rows[0]['last_topic']['id']);
        self::assertNull($rows[1]['last_topic']);
        self::assertSame(42, $rows[2]['last_topic']['id']);
        self::assertArrayNotHasKey('board_id', $rows[2]['last_topic']);
    }
}
