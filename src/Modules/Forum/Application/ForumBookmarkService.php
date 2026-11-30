<?php

declare(strict_types=1);

namespace Commerce\Modules\Forum\Application;

use Doctrine\DBAL\Connection;

final readonly class ForumBookmarkService
{
    public function __construct(private Connection $db)
    {
    }

    /** @return list<int> */
    public function forTopic(int $storeId, int $customerId, int $topicId): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(
            "SELECT bm.post_id FROM mc_forum_bookmark bm JOIN mc_forum_post p ON p.id=bm.post_id JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id WHERE bm.customer_id=? AND b.store_id=? AND t.id=? AND b.status='active' AND t.status='published' AND p.status='published'",
            [$customerId, $storeId, $topicId],
        ));
    }

    public function set(int $storeId, int $customerId, int $topicId, int $postId, bool $enabled): bool
    {
        return $this->db->transactional(function (Connection $db) use ($storeId, $customerId, $topicId, $postId, $enabled): bool {
            $found = $db->fetchOne("SELECT p.id FROM mc_forum_post p JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id WHERE p.id=? AND t.id=? AND b.store_id=? AND b.status='active' AND t.status='published' AND p.status='published' FOR UPDATE", [$postId, $topicId, $storeId]);
            if ($found === false) {
                return false;
            }
            if ($enabled) {
                $db->executeStatement('INSERT INTO mc_forum_bookmark(customer_id,post_id,created_at) VALUES (?,?,UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE post_id=VALUES(post_id)', [$customerId, $postId]);
            } else {
                $db->delete('mc_forum_bookmark', ['customer_id' => $customerId, 'post_id' => $postId]);
            }
            return true;
        });
    }

    /** @return list<array<string,mixed>> */
    public function list(int $storeId, int $customerId, int $page): array
    {
        $offset = (max(1, min(1000, $page)) - 1) * 30;
        return $this->db->fetchAllAssociative(
            "SELECT p.id AS post_id,t.id AS topic_id,t.title,t.slug,b.name AS board_name,LEFT(p.body_text,400) AS excerpt,bm.created_at,
                 (SELECT COUNT(*) FROM mc_forum_post prev WHERE prev.topic_id=t.id AND prev.status='published' AND prev.id<=p.id) AS position
             FROM mc_forum_bookmark bm JOIN mc_forum_post p ON p.id=bm.post_id JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id
             WHERE bm.customer_id=? AND b.store_id=? AND b.status='active' AND t.status='published' AND p.status='published'
             ORDER BY bm.created_at DESC,bm.post_id DESC LIMIT 31 OFFSET {$offset}",
            [$customerId, $storeId],
        );
    }
}
