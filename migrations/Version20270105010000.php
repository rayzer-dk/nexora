<?php

declare(strict_types=1);

namespace Commerce\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270105010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Forum category appearance and normalized topic tags.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE mc_forum_board ADD appearance_color VARCHAR(16) NOT NULL DEFAULT 'default', ADD appearance_icon VARCHAR(32) NOT NULL DEFAULT 'messages-square'");
        $this->addSql("CREATE TABLE mc_forum_topic_tag (topic_id BIGINT UNSIGNED NOT NULL, tag VARCHAR(40) NOT NULL COLLATE utf8mb4_bin, PRIMARY KEY(topic_id,tag), INDEX idx_forum_tag_topic(tag,topic_id), CONSTRAINT fk_forum_tag_topic FOREIGN KEY(topic_id) REFERENCES mc_forum_topic(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mc_forum_topic_tag');
        $this->addSql('ALTER TABLE mc_forum_board DROP appearance_color, DROP appearance_icon');
    }
}
