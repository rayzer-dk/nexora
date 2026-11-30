<?php

declare(strict_types=1);

namespace Commerce\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270106010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Private bookmarks for forum posts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE mc_forum_bookmark (customer_id BIGINT UNSIGNED NOT NULL, post_id BIGINT UNSIGNED NOT NULL, created_at DATETIME(6) NOT NULL, PRIMARY KEY(customer_id,post_id), INDEX idx_forum_bookmark_post(post_id), INDEX idx_forum_bookmark_date(customer_id,created_at), CONSTRAINT fk_forum_bookmark_customer FOREIGN KEY(customer_id) REFERENCES mc_customer(id) ON DELETE CASCADE, CONSTRAINT fk_forum_bookmark_post FOREIGN KEY(post_id) REFERENCES mc_forum_post(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mc_forum_bookmark');
    }
}
