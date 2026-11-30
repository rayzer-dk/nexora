<?php

declare(strict_types=1);

namespace Commerce\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270107010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Forum reply references and private in-app notifications.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mc_forum_post ADD reply_to_post_id BIGINT UNSIGNED DEFAULT NULL, ADD INDEX idx_forum_reply_to(reply_to_post_id), ADD CONSTRAINT fk_forum_reply_to FOREIGN KEY(reply_to_post_id) REFERENCES mc_forum_post(id) ON DELETE SET NULL');
        $this->addSql("CREATE TABLE mc_forum_inbox (customer_id BIGINT UNSIGNED NOT NULL, post_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(16) NOT NULL, created_at DATETIME(6) NOT NULL, read_at DATETIME(6) DEFAULT NULL, PRIMARY KEY(customer_id,post_id), INDEX idx_forum_inbox_post(post_id), INDEX idx_forum_inbox_unread(customer_id,read_at,created_at), CONSTRAINT fk_forum_inbox_customer FOREIGN KEY(customer_id) REFERENCES mc_customer(id) ON DELETE CASCADE, CONSTRAINT fk_forum_inbox_post FOREIGN KEY(post_id) REFERENCES mc_forum_post(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mc_forum_inbox');
        $this->addSql('ALTER TABLE mc_forum_post DROP FOREIGN KEY fk_forum_reply_to, DROP INDEX idx_forum_reply_to, DROP reply_to_post_id');
    }
}
