<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link each firmware to its currently selected configuration revision.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            ALTER TABLE firmwares
            ADD current_configuration_revision_id CHAR(36) DEFAULT NULL
            COMMENT '(DC2Type:guid)'
        ");

        $this->addSql("
            CREATE INDEX idx_firmware_current_configuration_revision
            ON firmwares (current_configuration_revision_id)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("
            DROP INDEX idx_firmware_current_configuration_revision
            ON firmwares
        ");

        $this->addSql("
            ALTER TABLE firmwares
            DROP current_configuration_revision_id
        ");
    }
}
