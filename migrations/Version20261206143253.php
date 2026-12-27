<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the Device and ProjectType catalog tables.
 */
final class Version20261206143253 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the devices and project_types tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE devices (
                id CHAR(36) NOT NULL,
                project_id CHAR(36) NOT NULL,
                name VARCHAR(120) NOT NULL,
                status VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_device_project (project_id),
                INDEX idx_device_status (status),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE project_types (
                id CHAR(36) NOT NULL,
                code VARCHAR(64) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_project_type_status (status),
                UNIQUE INDEX uniq_project_type_code (code),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE devices');
        $this->addSql('DROP TABLE project_types');
    }
}
