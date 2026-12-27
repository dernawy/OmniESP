<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the initial users table for the OmniESP User module.
 *
 * This migration establishes the persistent user account structure,
 * including UUID identity, profile information, login identifiers,
 * credentials, global roles, account lifecycle status and timestamps.
 *
 * Email addresses and usernames are protected by unique indexes.
 *
 * The migration deliberately does not create Messenger infrastructure
 * tables. Those tables belong to a separate infrastructure migration.
 */
final class Version20261114235540 extends AbstractMigration
{
    /**
     * Returns the purpose of this migration.
     *
     * @return string Migration description.
     */
    public function getDescription(): string
    {
        return 'Create the initial users table for the User module.';
    }

    /**
     * Applies the migration by creating the users table.
     *
     * UUIDs are stored as CHAR(36), and the account status is stored
     * as a string corresponding to the UserStatus backed enum.
     *
     * @param Schema $schema Current database schema.
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE users (
                id CHAR(36) NOT NULL,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                username VARCHAR(50) NOT NULL,
                email VARCHAR(180) NOT NULL,
                password VARCHAR(255) DEFAULT NULL,
                roles JSON NOT NULL,
                status VARCHAR(30) NOT NULL,
                email_verified_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                last_login_at DATETIME DEFAULT NULL,
                UNIQUE INDEX UNIQ_1483A5E9F85E0677 (username),
                UNIQUE INDEX UNIQ_1483A5E9E7927C74 (email),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    /**
     * Reverts this migration by removing the users table.
     *
     * This operation permanently removes the user records stored
     * in that table. It should only be executed when intentionally
     * rolling back this migration.
     *
     * @param Schema $schema Current database schema.
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE users');
    }
}
