<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261121231703 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE configuration_template (id CHAR(36) NOT NULL, code VARCHAR(80) NOT NULL, name VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, version INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_configuration_template_status (status), UNIQUE INDEX uniq_configuration_template_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE configuration_template_feature (id CHAR(36) NOT NULL, feature_definition_id CHAR(36) NOT NULL, parameter_values JSON NOT NULL, position INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, template_id CHAR(36) NOT NULL, INDEX idx_template_feature_definition (feature_definition_id), INDEX idx_template_feature_position (template_id, position), UNIQUE INDEX uniq_template_feature (template_id, feature_definition_id), INDEX IDX_6AB786C05DA0FB8 (template_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_device_assignment (id CHAR(36) NOT NULL, device_id CHAR(36) NOT NULL, role VARCHAR(20) NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, configuration_id CHAR(36) NOT NULL, INDEX idx_feature_device_assignment_device (device_id), INDEX idx_feature_device_assignment_active (is_active), UNIQUE INDEX uniq_feature_device_assignment_configuration_device (configuration_id, device_id), INDEX IDX_7B49668173F32DD8 (configuration_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feature_parameter_value (id CHAR(36) NOT NULL, parameter_definition_id CHAR(36) NOT NULL, value JSON DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, configuration_id CHAR(36) NOT NULL, INDEX idx_feature_parameter_value_parameter (parameter_definition_id), UNIQUE INDEX uniq_feature_parameter_value_configuration_parameter (configuration_id, parameter_definition_id), INDEX IDX_1DA0384073F32DD8 (configuration_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_feature_configuration (id CHAR(36) NOT NULL, project_id CHAR(36) NOT NULL, feature_definition_id CHAR(36) NOT NULL, configuration_schema_version INT NOT NULL, status VARCHAR(20) NOT NULL, position INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_project_feature_configuration_project (project_id), INDEX idx_project_feature_configuration_feature (feature_definition_id), INDEX idx_project_feature_configuration_status (status), UNIQUE INDEX uniq_project_feature_configuration_project_feature (project_id, feature_definition_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE configuration_template_feature ADD CONSTRAINT FK_6AB786C05DA0FB8 FOREIGN KEY (template_id) REFERENCES configuration_template (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feature_device_assignment ADD CONSTRAINT FK_7B49668173F32DD8 FOREIGN KEY (configuration_id) REFERENCES project_feature_configuration (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feature_parameter_value ADD CONSTRAINT FK_1DA0384073F32DD8 FOREIGN KEY (configuration_id) REFERENCES project_feature_configuration (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE configuration_template_feature DROP FOREIGN KEY FK_6AB786C05DA0FB8');
        $this->addSql('ALTER TABLE feature_device_assignment DROP FOREIGN KEY FK_7B49668173F32DD8');
        $this->addSql('ALTER TABLE feature_parameter_value DROP FOREIGN KEY FK_1DA0384073F32DD8');
        $this->addSql('DROP TABLE configuration_template');
        $this->addSql('DROP TABLE configuration_template_feature');
        $this->addSql('DROP TABLE feature_device_assignment');
        $this->addSql('DROP TABLE feature_parameter_value');
        $this->addSql('DROP TABLE project_feature_configuration');
    }
}
