<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist build monitor ownership and progress, and firmware soft deletion state.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE build_jobs ADD submitted_by_user_id CHAR(36) DEFAULT NULL COMMENT '(DC2Type:guid)', ADD progress SMALLINT NOT NULL DEFAULT 0, ADD stage VARCHAR(120) NOT NULL DEFAULT 'Queued', ADD monitor_output LONGTEXT NOT NULL");
        $this->addSql('CREATE INDEX idx_build_job_submitter_status ON build_jobs (submitted_by_user_id, status)');
        $this->addSql("ALTER TABLE firmwares ADD deleted_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        $this->addSql('DROP INDEX uniq_firmware_project_device_version ON firmwares');
        $this->addSql('CREATE INDEX idx_firmware_project_device_version ON firmwares (project_id, device_id, version)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_build_job_submitter_status ON build_jobs');
        $this->addSql('ALTER TABLE build_jobs DROP submitted_by_user_id, DROP progress, DROP stage, DROP monitor_output');
        $this->addSql('ALTER TABLE firmwares DROP deleted_at');
        $this->addSql('DROP INDEX idx_firmware_project_device_version ON firmwares');
        $this->addSql('CREATE UNIQUE INDEX uniq_firmware_project_device_version ON firmwares (project_id, device_id, version)');
    }
}
