<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create user library, library version and project library selection tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE user_libraries (
                id CHAR(36) NOT NULL,
                owner_id CHAR(36) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_user_library_owner_status (owner_id, status),
                INDEX idx_user_library_updated_at (updated_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE user_library_versions (
                id CHAR(36) NOT NULL,
                library_id CHAR(36) NOT NULL,
                version VARCHAR(64) NOT NULL,
                original_filename VARCHAR(255) NOT NULL,
                storage_key VARCHAR(512) NOT NULL,
                sha256 VARCHAR(64) NOT NULL,
                size_bytes BIGINT NOT NULL,
                status VARCHAR(30) NOT NULL,
                created_at DATETIME NOT NULL,
                validated_at DATETIME DEFAULT NULL,
                rejection_reason VARCHAR(1000) DEFAULT NULL,
                INDEX idx_user_library_version_status (library_id, status),
                UNIQUE INDEX uniq_user_library_version_number (library_id, version),
                UNIQUE INDEX uniq_user_library_archive_storage_key (storage_key),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE project_library_selection (
                id CHAR(36) NOT NULL,
                project_id CHAR(36) NOT NULL,
                library_id CHAR(36) NOT NULL,
                version_id CHAR(36) NOT NULL,
                selected_by CHAR(36) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_project_library_selection_project (project_id),
                INDEX idx_project_library_selection_version (version_id),
                UNIQUE INDEX uniq_project_library_selection (project_id, library_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE project_library_selection');
        $this->addSql('DROP TABLE user_library_versions');
        $this->addSql('DROP TABLE user_libraries');
    }
}
