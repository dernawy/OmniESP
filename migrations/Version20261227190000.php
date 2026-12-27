<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable firmware configuration revisions and generation attempt history.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            CREATE TABLE firmware_configuration_revisions (
                id CHAR(36) NOT NULL COMMENT '(DC2Type:guid)',
                firmware_id CHAR(36) NOT NULL COMMENT '(DC2Type:guid)',
                revision_number INT NOT NULL,
                configuration LONGTEXT NOT NULL COMMENT '(DC2Type:json)',
                checksum VARCHAR(64) NOT NULL,
                created_by_user_id CHAR(36) DEFAULT NULL COMMENT '(DC2Type:guid)',
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                PRIMARY KEY(id),
                UNIQUE INDEX uniq_firmware_configuration_revision_number (firmware_id, revision_number),
                INDEX idx_firmware_configuration_revision_created (firmware_id, created_at)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        ");

        $this->addSql("
            CREATE TABLE firmware_generation_attempts (
                id CHAR(36) NOT NULL COMMENT '(DC2Type:guid)',
                firmware_id CHAR(36) NOT NULL COMMENT '(DC2Type:guid)',
                configuration_revision_id CHAR(36) NOT NULL COMMENT '(DC2Type:guid)',
                snapshot LONGTEXT NOT NULL COMMENT '(DC2Type:json)',
                snapshot_checksum VARCHAR(64) NOT NULL,
                status VARCHAR(20) NOT NULL,
                source_files LONGTEXT NOT NULL COMMENT '(DC2Type:json)',
                manifest_checksum VARCHAR(64) DEFAULT NULL,
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                started_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                heartbeat_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                lease_expires_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                progress SMALLINT DEFAULT NULL,
                message VARCHAR(255) DEFAULT NULL,
                error LONGTEXT DEFAULT NULL,
                finished_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                PRIMARY KEY(id),
                INDEX idx_firmware_generation_attempt_firmware (firmware_id, created_at),
                INDEX idx_firmware_generation_attempt_status_lease (status, lease_expires_at)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE firmware_generation_attempts');
        $this->addSql('DROP TABLE firmware_configuration_revisions');
    }
}
