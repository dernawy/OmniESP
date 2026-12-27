<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261115210319 extends AbstractMigration
{
    /**
     * Describes the purpose of this migration.
     */
    public function getDescription(): string
    {
        return 'Adds a pending email address to user accounts for the email-change verification workflow.';
    }

    /**
     * Adds the pending email column and its unique index.
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE users ADD pending_email VARCHAR(180) DEFAULT NULL'
        );

        $this->addSql(
            'CREATE UNIQUE INDEX UNIQ_1483A5E97807FE7C ON users (pending_email)'
        );
    }

    /**
     * Removes the pending email column and its unique index.
     */
    public function down(Schema $schema): void
    {
        $this->addSql(
            'DROP INDEX UNIQ_1483A5E97807FE7C ON users'
        );

        $this->addSql(
            'ALTER TABLE users DROP pending_email'
        );
    }
}
