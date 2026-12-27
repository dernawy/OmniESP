<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219161200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add heartbeat tracking to deployment jobs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE deployment_jobs ADD heartbeat_at DATETIME DEFAULT NULL',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE deployment_jobs DROP heartbeat_at',
        );
    }
}
