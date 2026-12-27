<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261117023329 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE hardware_model_specification ADD ram_kb INT DEFAULT NULL, ADD rom_kb INT DEFAULT NULL, ADD adc_channels INT DEFAULT NULL, ADD dac_channels INT DEFAULT NULL, ADD pwm_channels INT DEFAULT NULL');
        $this->addSql('ALTER TABLE hardware_resource ADD unit VARCHAR(50) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE hardware_model_specification DROP ram_kb, DROP rom_kb, DROP adc_channels, DROP dac_channels, DROP pwm_channels');
        $this->addSql('ALTER TABLE hardware_resource DROP unit');
    }
}
