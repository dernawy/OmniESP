<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */

final class Version20261218140058 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create Monitoring tables for device connections, telemetry readings and diagnostic events.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE device_connections (
                id CHAR(36) NOT NULL,
                device_id CHAR(36) NOT NULL,
                status VARCHAR(20) NOT NULL,
                last_heartbeat_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_device_connections_status (status),
                INDEX idx_device_connections_heartbeat (last_heartbeat_at),
                UNIQUE INDEX uniq_device_connections_device (device_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE device_diagnostic_events (
                id CHAR(36) NOT NULL,
                device_id CHAR(36) NOT NULL,
                event_code VARCHAR(100) NOT NULL,
                severity VARCHAR(20) NOT NULL,
                message LONGTEXT NOT NULL,
                occurred_at DATETIME NOT NULL,
                received_at DATETIME NOT NULL,
                resolved_at DATETIME DEFAULT NULL,
                INDEX idx_device_diagnostic_device_occurred (
                    device_id,
                    occurred_at,
                    received_at
                ),
                INDEX idx_device_diagnostic_severity (severity),
                INDEX idx_device_diagnostic_resolved (resolved_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'CREATE TABLE device_telemetry_readings (
                id CHAR(36) NOT NULL,
                device_id CHAR(36) NOT NULL,
                metric_name VARCHAR(100) NOT NULL,
                metric_value DOUBLE PRECISION NOT NULL,
                unit VARCHAR(32) DEFAULT NULL,
                measured_at DATETIME NOT NULL,
                received_at DATETIME NOT NULL,
                INDEX idx_device_telemetry_device_measured (
                    device_id,
                    measured_at,
                    received_at
                ),
                INDEX idx_device_telemetry_metric_measured (
                    metric_name,
                    measured_at,
                    received_at
                ),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE device_telemetry_readings');
        $this->addSql('DROP TABLE device_diagnostic_events');
        $this->addSql('DROP TABLE device_connections');
    }
}
