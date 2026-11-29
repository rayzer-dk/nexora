<?php

declare(strict_types=1);

namespace Commerce\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270104010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index cross-locale SEO path resolution without scanning all routes of a store.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_seo_route_store_hash_locale ON mc_seo_route (store_id, path_hash, locale)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_seo_route_store_hash_locale ON mc_seo_route');
    }
}
