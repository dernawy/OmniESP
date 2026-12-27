<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261116120422 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE hardware_component (id CHAR(36) NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, category VARCHAR(255) NOT NULL, manufacturer_name VARCHAR(150) DEFAULT NULL, model_reference VARCHAR(120) DEFAULT NULL, description LONGTEXT DEFAULT NULL, datasheet_url VARCHAR(2048) DEFAULT NULL, is_integrated_component TINYINT NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_component_connection (id CHAR(36) NOT NULL, connection_type VARCHAR(255) NOT NULL, signals JSON NOT NULL, requires_physical_pins TINYINT NOT NULL, is_active TINYINT NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, component_id CHAR(36) NOT NULL, hardware_model_id CHAR(36) NOT NULL, interface_id CHAR(36) DEFAULT NULL, INDEX IDX_4C69D325E2ABAFFF (component_id), INDEX IDX_4C69D325A4D406A0 (hardware_model_id), INDEX IDX_4C69D325AB0BE982 (interface_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_family (id CHAR(36) NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(120) NOT NULL, platform_type VARCHAR(32) NOT NULL, description LONGTEXT DEFAULT NULL, is_active TINYINT NOT NULL, sort_order INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_D4910E7077153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_interface (id CHAR(36) NOT NULL, code VARCHAR(32) NOT NULL, type VARCHAR(255) NOT NULL, name VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, maximum_frequency_hz BIGINT DEFAULT NULL, is_hardware_peripheral TINYINT NOT NULL, supports_multiple_devices TINYINT NOT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, hardware_model_id CHAR(36) NOT NULL, INDEX IDX_DC91995FA4D406A0 (hardware_model_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_interface_pin_assignment (id CHAR(36) NOT NULL, signal_name VARCHAR(32) NOT NULL, is_required TINYINT NOT NULL, is_default TINYINT NOT NULL, created_at DATETIME NOT NULL, interface_id CHAR(36) NOT NULL, pin_id CHAR(36) NOT NULL, INDEX IDX_966AD4C7AB0BE982 (interface_id), INDEX IDX_966AD4C76C3B254C (pin_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_manufacturer (id CHAR(36) NOT NULL, code VARCHAR(64) NOT NULL, name VARCHAR(160) NOT NULL, website_url VARCHAR(2048) DEFAULT NULL, description LONGTEXT DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_B02B31BE77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_model (id CHAR(36) NOT NULL, model_code VARCHAR(100) NOT NULL, name VARCHAR(160) NOT NULL, support_level VARCHAR(24) NOT NULL, description LONGTEXT DEFAULT NULL, datasheet_url VARCHAR(2048) DEFAULT NULL, documentation_url VARCHAR(2048) DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, manufacturer_id CHAR(36) NOT NULL, family_id CHAR(36) NOT NULL, INDEX IDX_113FD09DA23B42D (manufacturer_id), INDEX IDX_113FD09DC35E566A (family_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_pin (id CHAR(36) NOT NULL, identifier VARCHAR(40) NOT NULL, label VARCHAR(100) NOT NULL, physical_number INT DEFAULT NULL, type VARCHAR(255) NOT NULL, capabilities JSON NOT NULL, maximum_voltage_mv INT DEFAULT NULL, is_boot_strapping TINYINT NOT NULL, is_reserved TINYINT NOT NULL, is_active TINYINT NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, hardware_model_id CHAR(36) NOT NULL, INDEX IDX_72247056A4D406A0 (hardware_model_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_resource (id CHAR(36) NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(120) NOT NULL, type VARCHAR(255) NOT NULL, sharing_policy VARCHAR(255) NOT NULL, capacity INT DEFAULT NULL, capacity_unit VARCHAR(40) DEFAULT NULL, description LONGTEXT DEFAULT NULL, is_active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, hardware_model_id CHAR(36) NOT NULL, hardware_pin_id CHAR(36) DEFAULT NULL, hardware_interface_id CHAR(36) DEFAULT NULL, INDEX IDX_61304551A4D406A0 (hardware_model_id), INDEX IDX_613045511D4C0A67 (hardware_pin_id), INDEX IDX_61304551262A3EE0 (hardware_interface_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE hardware_resource_allocation (id CHAR(36) NOT NULL, project_reference VARCHAR(64) NOT NULL, consumer_reference VARCHAR(160) NOT NULL, quantity INT NOT NULL, sharing_key VARCHAR(120) DEFAULT NULL, status VARCHAR(255) NOT NULL, reason LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, resource_id CHAR(36) NOT NULL, INDEX IDX_CCDC7DA589329D25 (resource_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE hardware_component_connection ADD CONSTRAINT FK_4C69D325E2ABAFFF FOREIGN KEY (component_id) REFERENCES hardware_component (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_component_connection ADD CONSTRAINT FK_4C69D325A4D406A0 FOREIGN KEY (hardware_model_id) REFERENCES hardware_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_component_connection ADD CONSTRAINT FK_4C69D325AB0BE982 FOREIGN KEY (interface_id) REFERENCES hardware_interface (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_interface ADD CONSTRAINT FK_DC91995FA4D406A0 FOREIGN KEY (hardware_model_id) REFERENCES hardware_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_interface_pin_assignment ADD CONSTRAINT FK_966AD4C7AB0BE982 FOREIGN KEY (interface_id) REFERENCES hardware_interface (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_interface_pin_assignment ADD CONSTRAINT FK_966AD4C76C3B254C FOREIGN KEY (pin_id) REFERENCES hardware_pin (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_model ADD CONSTRAINT FK_113FD09DA23B42D FOREIGN KEY (manufacturer_id) REFERENCES hardware_manufacturer (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_model ADD CONSTRAINT FK_113FD09DC35E566A FOREIGN KEY (family_id) REFERENCES hardware_family (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_pin ADD CONSTRAINT FK_72247056A4D406A0 FOREIGN KEY (hardware_model_id) REFERENCES hardware_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_resource ADD CONSTRAINT FK_61304551A4D406A0 FOREIGN KEY (hardware_model_id) REFERENCES hardware_model (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_resource ADD CONSTRAINT FK_613045511D4C0A67 FOREIGN KEY (hardware_pin_id) REFERENCES hardware_pin (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_resource ADD CONSTRAINT FK_61304551262A3EE0 FOREIGN KEY (hardware_interface_id) REFERENCES hardware_interface (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE hardware_resource_allocation ADD CONSTRAINT FK_CCDC7DA589329D25 FOREIGN KEY (resource_id) REFERENCES hardware_resource (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE hardware_component_connection DROP FOREIGN KEY FK_4C69D325E2ABAFFF');
        $this->addSql('ALTER TABLE hardware_component_connection DROP FOREIGN KEY FK_4C69D325A4D406A0');
        $this->addSql('ALTER TABLE hardware_component_connection DROP FOREIGN KEY FK_4C69D325AB0BE982');
        $this->addSql('ALTER TABLE hardware_interface DROP FOREIGN KEY FK_DC91995FA4D406A0');
        $this->addSql('ALTER TABLE hardware_interface_pin_assignment DROP FOREIGN KEY FK_966AD4C7AB0BE982');
        $this->addSql('ALTER TABLE hardware_interface_pin_assignment DROP FOREIGN KEY FK_966AD4C76C3B254C');
        $this->addSql('ALTER TABLE hardware_model DROP FOREIGN KEY FK_113FD09DA23B42D');
        $this->addSql('ALTER TABLE hardware_model DROP FOREIGN KEY FK_113FD09DC35E566A');
        $this->addSql('ALTER TABLE hardware_pin DROP FOREIGN KEY FK_72247056A4D406A0');
        $this->addSql('ALTER TABLE hardware_resource DROP FOREIGN KEY FK_61304551A4D406A0');
        $this->addSql('ALTER TABLE hardware_resource DROP FOREIGN KEY FK_613045511D4C0A67');
        $this->addSql('ALTER TABLE hardware_resource DROP FOREIGN KEY FK_61304551262A3EE0');
        $this->addSql('ALTER TABLE hardware_resource_allocation DROP FOREIGN KEY FK_CCDC7DA589329D25');
        $this->addSql('DROP TABLE hardware_component');
        $this->addSql('DROP TABLE hardware_component_connection');
        $this->addSql('DROP TABLE hardware_family');
        $this->addSql('DROP TABLE hardware_interface');
        $this->addSql('DROP TABLE hardware_interface_pin_assignment');
        $this->addSql('DROP TABLE hardware_manufacturer');
        $this->addSql('DROP TABLE hardware_model');
        $this->addSql('DROP TABLE hardware_pin');
        $this->addSql('DROP TABLE hardware_resource');
        $this->addSql('DROP TABLE hardware_resource_allocation');
    }
}
