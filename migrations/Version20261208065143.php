<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the Firmware module persistence table.
 *
 * Stores firmware identity, generation inputs, source-file metadata,
 * generation attempts, worker leases, and optimistic-lock versioning.
 *
 * Generated source contents are stored by the filesystem artifact adapter,
 * not in the source_files JSON column.
 */
final class Version20261208065143 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the firmware table with generation metadata, attempt tracking and recovery leases.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE firmwares (
                id CHAR(36) NOT NULL,
                project_id CHAR(36) NOT NULL,
                device_id CHAR(36) NOT NULL,
                name VARCHAR(120) NOT NULL,
                version VARCHAR(64) NOT NULL,
                status VARCHAR(20) NOT NULL,
                source_files JSON NOT NULL,
                manifest_checksum VARCHAR(64) DEFAULT NULL,
                generation_configuration JSON DEFAULT NULL,
                generation_snapshot JSON DEFAULT NULL,
                generation_snapshot_checksum VARCHAR(64) DEFAULT NULL,
                generation_attempt_id VARCHAR(36) DEFAULT NULL,
                generation_started_at DATETIME DEFAULT NULL,
                generation_heartbeat_at DATETIME DEFAULT NULL,
                generation_lease_expires_at DATETIME DEFAULT NULL,
                lock_version INT DEFAULT 1 NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                generated_at DATETIME DEFAULT NULL,
                INDEX idx_firmware_project (project_id),
                INDEX idx_firmware_device (device_id),
                INDEX idx_firmware_status (status),
                INDEX idx_firmware_generation_recovery (status, generation_lease_expires_at),
                UNIQUE INDEX uniq_firmware_project_device_version (project_id, device_id, version),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        // Dropping this table permanently deletes all persisted firmware records.
        $this->addSql('DROP TABLE firmwares');
    }
}
