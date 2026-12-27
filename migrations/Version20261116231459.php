<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261116231459 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE hardware_model_specification (id CHAR(36) NOT NULL, architecture VARCHAR(150) DEFAULT NULL, processor VARCHAR(150) DEFAULT NULL, cpu_frequency_hz BIGINT DEFAULT NULL, flash_memory_kb INT DEFAULT NULL, ram_memory_kb INT DEFAULT NULL, rom_memory_kb INT DEFAULT NULL, connectivity JSON NOT NULL, gpio_count INT DEFAULT NULL, adc_channel_count INT DEFAULT NULL, dac_channel_count INT DEFAULT NULL, pwm_channel_count INT DEFAULT NULL, minimum_operating_temperature_celsius SMALLINT DEFAULT NULL, maximum_operating_temperature_celsius SMALLINT DEFAULT NULL, operating_voltage_minimum_millivolts INT DEFAULT NULL, operating_voltage_maximum_millivolts INT DEFAULT NULL, logic_voltage_minimum_millivolts INT DEFAULT NULL, logic_voltage_maximum_millivolts INT DEFAULT NULL, supported_features JSON NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, hardware_model_id CHAR(36) NOT NULL, UNIQUE INDEX UNIQ_53715979A4D406A0 (hardware_model_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE hardware_model_specification ADD CONSTRAINT FK_53715979A4D406A0 FOREIGN KEY (hardware_model_id) REFERENCES hardware_model (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE hardware_model_specification DROP FOREIGN KEY FK_53715979A4D406A0');
        $this->addSql('DROP TABLE hardware_model_specification');
    }
}
