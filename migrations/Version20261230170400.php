<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230170400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track completion of firmware deletion filesystem cleanup.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            ALTER TABLE firmwares
            ADD deletion_cleanup_completed TINYINT(1) DEFAULT NULL
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("
            ALTER TABLE firmwares
            DROP deletion_cleanup_completed
        ");
    }
}
