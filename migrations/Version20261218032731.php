<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218032731 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE build_jobs (id CHAR(36) NOT NULL, firmware_id CHAR(36) NOT NULL, project_id CHAR(36) NOT NULL, platform_code VARCHAR(100) NOT NULL, environment VARCHAR(100) NOT NULL, status VARCHAR(255) NOT NULL, attempt_count INT NOT NULL, created_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, result_data JSON DEFAULT NULL, failure_message LONGTEXT DEFAULT NULL, lock_version INT DEFAULT 1 NOT NULL, INDEX idx_build_job_status_created (status, created_at), INDEX idx_build_job_firmware (firmware_id), INDEX idx_build_job_project (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE build_jobs');
    }
}
