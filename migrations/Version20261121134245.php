<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261121134245 extends AbstractMigration
{
    /**
     * Returns a description of the FeatureCatalog database schema migration.
     *
     * This migration creates the initial FeatureCatalog persistence schema,
     * including categories, feature definitions, parameter definitions,
     * dependencies, providers, indexes, unique constraints and foreign keys.
     *
     * @return string A description of the migration.
     */
    public function getDescription(): string
    {
        return 'Creates the initial FeatureCatalog database schema.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE feature_category (id CHAR(36) NOT NULL, code VARCHAR(80) NOT NULL, name VARCHAR(160) NOT NULL, description LONGTEXT DEFAULT NULL, position INT NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, parent_id CHAR(36) DEFAULT NULL, INDEX idx_feature_category_parent_active (parent_id, is_active), INDEX idx_feature_category_position (position), UNIQUE INDEX uniq_feature_category_code (code), INDEX IDX_7FA1B6FE727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_definition (id CHAR(36) NOT NULL, code VARCHAR(100) NOT NULL, name VARCHAR(180) NOT NULL, description LONGTEXT DEFAULT NULL, lifecycle_status VARCHAR(20) NOT NULL, configuration_schema_version INT NOT NULL, metadata JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, category_id CHAR(36) NOT NULL, INDEX idx_feature_definition_category_status (category_id, lifecycle_status), INDEX idx_feature_definition_status (lifecycle_status), UNIQUE INDEX uniq_feature_definition_code (code), INDEX IDX_7687C27012469DE2 (category_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_dependency (id CHAR(36) NOT NULL, dependency_type VARCHAR(20) NOT NULL, description LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, source_feature_id CHAR(36) NOT NULL, target_feature_id CHAR(36) NOT NULL, INDEX idx_feature_dependency_source (source_feature_id), INDEX idx_feature_dependency_target (target_feature_id), INDEX idx_feature_dependency_type (dependency_type), UNIQUE INDEX uniq_feature_dependency_source_target (source_feature_id, target_feature_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_parameter_definition (id CHAR(36) NOT NULL, code VARCHAR(100) NOT NULL, name VARCHAR(160) NOT NULL, description LONGTEXT DEFAULT NULL, data_type VARCHAR(20) NOT NULL, is_required TINYINT NOT NULL, default_value JSON DEFAULT NULL, validation_rules JSON NOT NULL, allowed_values JSON DEFAULT NULL, unit VARCHAR(40) DEFAULT NULL, position INT NOT NULL, is_advanced TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, feature_id CHAR(36) NOT NULL, INDEX idx_feature_parameter_feature_position (feature_id, position), INDEX idx_feature_parameter_advanced (feature_id, is_advanced), UNIQUE INDEX uniq_feature_parameter_code (feature_id, code), INDEX IDX_D782BD6160E4B879 (feature_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_provider (id CHAR(36) NOT NULL, code VARCHAR(100) NOT NULL, name VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, provider_type VARCHAR(20) NOT NULL, platform_code VARCHAR(100) NOT NULL, framework_name VARCHAR(150) DEFAULT NULL, toolchain_name VARCHAR(150) DEFAULT NULL, version_constraint VARCHAR(100) DEFAULT NULL, support_level VARCHAR(20) NOT NULL, metadata JSON NOT NULL, is_enabled TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, feature_definition_id CHAR(36) NOT NULL, INDEX idx_feature_provider_platform (platform_code), INDEX idx_feature_provider_support (support_level), INDEX idx_feature_provider_feature_platform (feature_definition_id, platform_code), INDEX idx_feature_provider_enabled (is_enabled), UNIQUE INDEX uniq_feature_provider_feature_code (feature_definition_id, code), INDEX IDX_EB29DCA3B8A00E59 (feature_definition_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE feature_category ADD CONSTRAINT FK_7FA1B6FE727ACA70 FOREIGN KEY (parent_id) REFERENCES feature_category (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE feature_definition ADD CONSTRAINT FK_7687C27012469DE2 FOREIGN KEY (category_id) REFERENCES feature_category (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE feature_dependency ADD CONSTRAINT FK_31EFB8AD1C50C95D FOREIGN KEY (source_feature_id) REFERENCES feature_definition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE feature_dependency ADD CONSTRAINT FK_31EFB8AD520860E8 FOREIGN KEY (target_feature_id) REFERENCES feature_definition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE feature_parameter_definition ADD CONSTRAINT FK_D782BD6160E4B879 FOREIGN KEY (feature_id) REFERENCES feature_definition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE feature_provider ADD CONSTRAINT FK_EB29DCA3B8A00E59 FOREIGN KEY (feature_definition_id) REFERENCES feature_definition (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE feature_category DROP FOREIGN KEY FK_7FA1B6FE727ACA70');
        $this->addSql('ALTER TABLE feature_definition DROP FOREIGN KEY FK_7687C27012469DE2');
        $this->addSql('ALTER TABLE feature_dependency DROP FOREIGN KEY FK_31EFB8AD1C50C95D');
        $this->addSql('ALTER TABLE feature_dependency DROP FOREIGN KEY FK_31EFB8AD520860E8');
        $this->addSql('ALTER TABLE feature_parameter_definition DROP FOREIGN KEY FK_D782BD6160E4B879');
        $this->addSql('ALTER TABLE feature_provider DROP FOREIGN KEY FK_EB29DCA3B8A00E59');
        $this->addSql('DROP TABLE feature_category');
        $this->addSql('DROP TABLE feature_definition');
        $this->addSql('DROP TABLE feature_dependency');
        $this->addSql('DROP TABLE feature_parameter_definition');
        $this->addSql('DROP TABLE feature_provider');
    }
}
