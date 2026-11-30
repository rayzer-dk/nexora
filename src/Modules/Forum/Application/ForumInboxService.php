<?php

declare(strict_types=1);

namespace Commerce\Modules\Forum\Application;

use Doctrine\DBAL\Connection;

final readonly class ForumInboxService
{
    private const VISIBLE = " JOIN mc_forum_post p ON p.id=n.post_id JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id WHERE n.customer_id=? AND b.store_id=? AND b.status='active' AND t.status='published' AND p.status='published'";

    public function __construct(private Connection $db)
    {
    }

    public function publish(int $storeId, int $postId): void
    {
        $post = $this->db->fetchAssociative("SELECT p.id,p.customer_id,p.body_text,p.reply_to_post_id,t.id AS topic_id,t.customer_id AS topic_author,q.customer_id AS quoted_author FROM mc_forum_post p JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id LEFT JOIN mc_forum_post q ON q.id=p.reply_to_post_id AND q.topic_id=t.id AND q.status='published' WHERE p.id=? AND b.store_id=? AND b.status='active' AND t.status='published' AND p.status='published'", [$postId, $storeId]);
        if (!is_array($post)) {
            return;
        }
        $actor = (int) ($post['customer_id'] ?? 0);
        $recipients = [];
        foreach ($this->db->fetchFirstColumn('SELECT s.customer_id FROM mc_forum_subscription s JOIN mc_customer c ON c.id=s.customer_id AND c.status=\'active\' WHERE s.store_id=? AND s.topic_id=?', [$storeId, (int) $post['topic_id']]) as $id) {
            $recipients[(int) $id] = 'following';
        }
        if ((int) ($post['topic_author'] ?? 0) > 0) {
            $recipients[(int) $post['topic_author']] = 'reply';
        }
        if ((int) ($post['quoted_author'] ?? 0) > 0) {
            $recipients[(int) $post['quoted_author']] = 'quote';
        }
        if (preg_match_all('/(?:^|[\s(])@([\p{L}\p{N}_-]{2,64})/u', (string) $post['body_text'], $matches) > 0) {
            $names = array_slice(array_values(array_unique(array_map(static fn (string $name): string => mb_strtolower($name, 'UTF-8'), $matches[1]))), 0, 20);
            $in = implode(',', array_fill(0, count($names), '?'));
            foreach ($this->db->fetchFirstColumn("SELECT fp.customer_id FROM mc_forum_profile fp JOIN mc_customer c ON c.id=fp.customer_id AND c.status='active' WHERE fp.store_id=? AND LOWER(fp.nickname) IN ({$in})", [$storeId, ...$names]) as $id) {
                $recipients[(int) $id] = 'mention';
            }
        }
        unset($recipients[$actor]);
        foreach ($recipients as $id => $kind) {
            $this->db->executeStatement("INSERT INTO mc_forum_inbox(customer_id,post_id,kind,created_at) SELECT id,?,?,UTC_TIMESTAMP(6) FROM mc_customer WHERE id=? AND status='active' ON DUPLICATE KEY UPDATE post_id=VALUES(post_id)", [$postId, $kind, $id]);
        }
    }

    public function count(int $storeId, int $customerId): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM mc_forum_inbox n' . self::VISIBLE . ' AND n.read_at IS NULL', [$customerId, $storeId]);
    }

    /** @return list<array<string,mixed>> */
    public function list(int $storeId, int $customerId, int $page): array
    {
        $offset = (max(1, min(1000, $page)) - 1) * 30;
        return $this->db->fetchAllAssociative(
            "SELECT n.kind,n.read_at,n.created_at,p.id AS post_id,p.customer_id AS author_id,LEFT(p.body_text,240) AS excerpt,t.id AS topic_id,t.title,t.slug,COALESCE(NULLIF((SELECT fp.nickname FROM mc_forum_profile fp WHERE fp.customer_id=p.customer_id AND fp.store_id=b.store_id LIMIT 1),''),CASE WHEN p.customer_id IS NOT NULL THEN CONCAT('member-',LOWER(SUBSTRING(SHA2(c.public_id,256),1,12)),'-',LOWER(CONV(c.id,10,36))) ELSE p.author_name END) AS author_name,
            (SELECT COUNT(*) FROM mc_forum_post pp WHERE pp.topic_id=t.id AND pp.status='published' AND pp.id<=p.id) AS position FROM mc_forum_inbox n" . str_replace(' WHERE n.customer_id=', ' LEFT JOIN mc_customer c ON c.id=p.customer_id WHERE n.customer_id=', self::VISIBLE) . " ORDER BY n.created_at DESC,n.post_id DESC LIMIT 31 OFFSET {$offset}", [$customerId,$storeId],
        );
    }

    /** @param list<int> $postIds */
    public function readPosts(int $storeId, int $customerId, array $postIds): void
    {
        if ($postIds === []) {
            return;
        }
        $in = implode(',', array_fill(0, count($postIds), '?'));
        $this->db->executeStatement('UPDATE mc_forum_inbox n JOIN mc_forum_post p ON p.id=n.post_id JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id SET n.read_at=UTC_TIMESTAMP(6) WHERE n.customer_id=? AND b.store_id=? AND n.read_at IS NULL AND n.post_id IN (' . $in . ')', [$customerId,$storeId,...$postIds]);
    }

    public function readAll(int $storeId, int $customerId): void
    {
        $this->db->executeStatement('UPDATE mc_forum_inbox n JOIN mc_forum_post p ON p.id=n.post_id JOIN mc_forum_topic t ON t.id=p.topic_id JOIN mc_forum_board b ON b.id=t.board_id SET n.read_at=UTC_TIMESTAMP(6) WHERE n.customer_id=? AND b.store_id=? AND n.read_at IS NULL', [$customerId,$storeId]);
    }
}
