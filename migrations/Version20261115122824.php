<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the persistence table for email verification tokens.
 *
 * This migration belongs to the User module's account verification
 * infrastructure.
 *
 * It deliberately creates only the email_verification_tokens table.
 * The Messenger transport table is managed by separate infrastructure
 * migrations and must not be created or dropped here.
 *
 * Database relationships:
 * - Each token belongs to one user.
 * - A user may have multiple historical verification tokens.
 * - Deleting a user automatically deletes their associated tokens.
 *
 * Security:
 * - Only SHA-256 token hashes are stored.
 * - The original verification tokens are never persisted.
 */
final class Version20261115122824 extends AbstractMigration
{
    /**
     * Describes the purpose of this migration.
     *
     * @return string Human-readable migration description.
     */
    public function getDescription(): string
    {
        return 'Create the email verification token table for the User module.';
    }

    /**
     * Applies the migration.
     *
     * Creates the token table, its indexes and its foreign key
     * relationship to the existing users table.
     *
     * @param Schema $schema Current database schema.
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE email_verification_tokens (
                id CHAR(36) NOT NULL,
                token_hash VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                used_at DATETIME DEFAULT NULL,
                invalidated_at DATETIME DEFAULT NULL,
                user_id CHAR(36) NOT NULL,
                UNIQUE INDEX UNIQ_C81CA2ACB3BC57DA (token_hash),
                INDEX IDX_C81CA2ACA76ED395 (user_id),
                INDEX IDX_EMAIL_VERIFICATION_EXPIRATION (expires_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'ALTER TABLE email_verification_tokens
             ADD CONSTRAINT FK_C81CA2ACA76ED395
             FOREIGN KEY (user_id)
             REFERENCES users (id)
             ON DELETE CASCADE'
        );
    }

    /**
     * Reverts the migration.
     *
     * Removes the foreign key and token table without modifying
     * users or Messenger infrastructure.
     *
     * @param Schema $schema Current database schema.
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE email_verification_tokens
             DROP FOREIGN KEY FK_C81CA2ACA76ED395'
        );

        $this->addSql(
            'DROP TABLE email_verification_tokens'
        );
    }
}
