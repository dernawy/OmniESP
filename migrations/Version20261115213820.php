<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261115213820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create email-change verification tokens.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE email_change_tokens (id CHAR(36) NOT NULL, token_hash VARCHAR(64) NOT NULL, pending_email VARCHAR(180) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL, used_at DATETIME DEFAULT NULL, invalidated_at DATETIME DEFAULT NULL, user_id CHAR(36) NOT NULL, UNIQUE INDEX UNIQ_505CEFB6B3BC57DA (token_hash), INDEX IDX_EMAIL_CHANGE_USER (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE email_change_tokens ADD CONSTRAINT FK_505CEFB6A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE email_change_tokens DROP FOREIGN KEY FK_505CEFB6A76ED395');
        $this->addSql('DROP TABLE email_change_tokens');
    }
}
