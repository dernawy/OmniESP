<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bind build jobs to their immutable firmware configuration revision and generation attempt.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            ALTER TABLE build_jobs
                ADD configuration_revision_id CHAR(36) DEFAULT NULL COMMENT '(DC2Type:guid)',
                ADD generation_attempt_id CHAR(36) DEFAULT NULL COMMENT '(DC2Type:guid)',
                ADD generation_snapshot_checksum VARCHAR(64) DEFAULT NULL
        ");

        $this->addSql("
            CREATE INDEX idx_build_job_generation_attempt
            ON build_jobs (generation_attempt_id)
        ");

        $this->addSql("
            CREATE INDEX idx_build_job_configuration_revision
            ON build_jobs (configuration_revision_id)
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("
            DROP INDEX idx_build_job_generation_attempt
            ON build_jobs
        ");

        $this->addSql("
            DROP INDEX idx_build_job_configuration_revision
            ON build_jobs
        ");

        $this->addSql("
            ALTER TABLE build_jobs
                DROP configuration_revision_id,
                DROP generation_attempt_id,
                DROP generation_snapshot_checksum
        ");
    }
}
