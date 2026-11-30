<?php

declare(strict_types=1);

namespace Commerce\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270108010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'One positive karma vote per member pair and store.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE mc_forum_karma (store_id BIGINT UNSIGNED NOT NULL, voter_id BIGINT UNSIGNED NOT NULL, recipient_id BIGINT UNSIGNED NOT NULL, created_at DATETIME(6) NOT NULL, PRIMARY KEY(store_id,voter_id,recipient_id), INDEX idx_forum_karma_recipient(store_id,recipient_id), CONSTRAINT chk_forum_karma_not_self CHECK(voter_id<>recipient_id), CONSTRAINT fk_forum_karma_voter FOREIGN KEY(voter_id) REFERENCES mc_customer(id) ON DELETE CASCADE, CONSTRAINT fk_forum_karma_recipient FOREIGN KEY(recipient_id) REFERENCES mc_customer(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mc_forum_karma');
    }
}
