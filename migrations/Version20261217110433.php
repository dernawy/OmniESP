<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217110433 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create device hardware assignments and project communication connections.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE device_hardware_assignment (
                id CHAR(36) NOT NULL,
                project_id CHAR(36) NOT NULL,
                device_id CHAR(36) NOT NULL,
                hardware_model_id CHAR(36) NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_device_hardware_assignment_project (project_id),
                INDEX idx_device_hardware_assignment_hardware_model (hardware_model_id),
                UNIQUE INDEX uniq_device_hardware_assignment_device (device_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE project_communication_connection (
                id CHAR(36) NOT NULL,
                project_id CHAR(36) NOT NULL,
                source_device_id CHAR(36) NOT NULL,
                target_device_id CHAR(36) NOT NULL,
                protocol VARCHAR(20) NOT NULL,
                communication_mode VARCHAR(20) NOT NULL,
                source_tx_pin VARCHAR(64) NOT NULL,
                source_rx_pin VARCHAR(64) NOT NULL,
                target_tx_pin VARCHAR(64) NOT NULL,
                target_rx_pin VARCHAR(64) NOT NULL,
                baud_rate INT NOT NULL,
                data_bits SMALLINT NOT NULL,
                parity VARCHAR(10) NOT NULL,
                stop_bits SMALLINT NOT NULL,
                is_active TINYINT NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_project_communication_connection_project (project_id),
                INDEX idx_project_communication_connection_source (source_device_id),
                INDEX idx_project_communication_connection_target (target_device_id),
                INDEX idx_project_communication_connection_active (is_active),
                UNIQUE INDEX uniq_project_communication_connection_devices (project_id, source_device_id, target_device_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE project_communication_connection');
        $this->addSql('DROP TABLE device_hardware_assignment');
    }
}
