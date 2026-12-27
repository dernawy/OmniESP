<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218001019 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the PlatformCatalog platform definitions table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE platform_definitions (
                id CHAR(36) NOT NULL,
                code VARCHAR(100) NOT NULL,
                name VARCHAR(120) NOT NULL,
                architecture VARCHAR(100) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                status VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_platform_definition_status (status),
                UNIQUE INDEX uniq_platform_definition_code (code),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE platform_definitions');
    }
}
