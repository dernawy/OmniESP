<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creates the database table used by Symfony Messenger's Doctrine transport.
 *
 * This table stores messages waiting to be processed by asynchronous workers,
 * including message payloads, headers, queue names and delivery timestamps.
 *
 * Infrastructure ownership:
 * - This migration belongs to the platform's messaging infrastructure.
 * - It is intentionally separate from the User module migrations.
 *
 * The table is required by the Doctrine Messenger transport configured
 * in config/packages/messenger.yaml.
 *
 * Rollback:
 * - Drops only the messenger_messages table.
 * - Does not modify application data or other module tables.
 */
final class Version20261115135802 extends AbstractMigration
{
    /**
     * Describes the purpose of this migration.
     */
    public function getDescription(): string
    {
        return 'Create the Doctrine Messenger transport table.';
    }

    /**
     * Creates the table used to persist asynchronous messages.
     *
     * The composite index supports efficient retrieval of messages
     * according to their queue, availability and delivery status.
     */
    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE messenger_messages (
                id BIGINT AUTO_INCREMENT NOT NULL,
                body LONGTEXT NOT NULL,
                headers LONGTEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                available_at DATETIME NOT NULL,
                delivered_at DATETIME DEFAULT NULL,
                INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750
                    (queue_name, available_at, delivered_at, id),
                PRIMARY KEY (id)
            )'
        );
    }

    /**
     * Removes the Messenger transport table.
     *
     * Warning: rolling back this migration deletes all messages currently
     * stored in the table, including messages awaiting processing.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE messenger_messages');
    }
}
