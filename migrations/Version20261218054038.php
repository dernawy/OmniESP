<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218054038 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the deployment jobs table.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE deployment_jobs (id CHAR(36) NOT NULL, project_id CHAR(36) NOT NULL, device_id CHAR(36) NOT NULL, firmware_id CHAR(36) NOT NULL, build_job_id CHAR(36) NOT NULL, strategy VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, attempt_count INT NOT NULL, failure_message LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, lock_version INT DEFAULT 1 NOT NULL, INDEX idx_deployment_jobs_project (project_id), INDEX idx_deployment_jobs_device (device_id), INDEX idx_deployment_jobs_firmware (firmware_id), INDEX idx_deployment_jobs_build (build_job_id), INDEX idx_deployment_jobs_status_created (status, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE deployment_jobs');
    }
}
