<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist queued firmware generation progress and safe failure messages.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE firmwares
                ADD generation_progress SMALLINT DEFAULT NULL,
                ADD generation_message VARCHAR(255) DEFAULT NULL,
                ADD generation_error LONGTEXT DEFAULT NULL'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE firmwares
                DROP generation_progress,
                DROP generation_message,
                DROP generation_error'
        );
    }
}