<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261206163356 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE project_drafts (id CHAR(36) NOT NULL, project_id CHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, description VARCHAR(2000) DEFAULT NULL, type_code VARCHAR(64) NOT NULL, metadata JSON NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_project_draft_project (project_id), INDEX idx_project_draft_status (status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_invitations (id CHAR(36) NOT NULL, email VARCHAR(254) NOT NULL, invited_by_user_id CHAR(36) NOT NULL, role VARCHAR(20) NOT NULL, token_hash VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, expires_at DATETIME NOT NULL, accepted_by_user_id CHAR(36) DEFAULT NULL, accepted_at DATETIME DEFAULT NULL, revoked_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, project_id CHAR(36) NOT NULL, INDEX idx_project_invitation_project (project_id), INDEX idx_project_invitation_email (email), INDEX idx_project_invitation_status (status), UNIQUE INDEX uniq_project_invitation_token (token_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_members (id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, role VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, project_id CHAR(36) NOT NULL, INDEX idx_project_member_user (user_id), INDEX idx_project_member_status (status), UNIQUE INDEX uniq_project_member_user (project_id, user_id), INDEX IDX_D3BEDE9A166D1F9C (project_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_revision_changes (id CHAR(36) NOT NULL, revision_id CHAR(36) NOT NULL, type VARCHAR(50) NOT NULL, path VARCHAR(255) NOT NULL, data JSON NOT NULL, actor_id CHAR(36) NOT NULL, occurred_at DATETIME NOT NULL, INDEX idx_project_change_revision (revision_id), INDEX idx_project_change_occurred (occurred_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_revisions (id CHAR(36) NOT NULL, project_id CHAR(36) NOT NULL, revision_number INT NOT NULL, previous_revision_id CHAR(36) DEFAULT NULL, author_id CHAR(36) NOT NULL, snapshot JSON NOT NULL, checksum VARCHAR(64) NOT NULL, published_at DATETIME NOT NULL, INDEX idx_project_revision_project (project_id), INDEX idx_project_revision_published (published_at), UNIQUE INDEX uniq_project_revision_number (project_id, revision_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE project_structure_nodes (id CHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, type VARCHAR(20) NOT NULL, position INT DEFAULT 0 NOT NULL, draft_id CHAR(36) NOT NULL, parent_id CHAR(36) DEFAULT NULL, INDEX idx_project_node_draft (draft_id), INDEX idx_project_node_parent (parent_id), INDEX idx_project_node_position (position), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE projects (id CHAR(36) NOT NULL, owner_id CHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, description VARCHAR(2000) DEFAULT NULL, type_code VARCHAR(64) NOT NULL, metadata JSON DEFAULT \'{}\' NOT NULL, status VARCHAR(20) NOT NULL, current_revision_id CHAR(36) DEFAULT NULL, revision_number INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, current_draft_id CHAR(36) DEFAULT NULL, UNIQUE INDEX UNIQ_5C93B3A47F8BBFFB (current_draft_id), INDEX idx_project_owner (owner_id), INDEX idx_project_status (status), INDEX idx_project_updated_at (updated_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE project_invitations ADD CONSTRAINT FK_EBE8E755166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_members ADD CONSTRAINT FK_D3BEDE9A166D1F9C FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_structure_nodes ADD CONSTRAINT FK_F0DD2B9AE2F3C5D1 FOREIGN KEY (draft_id) REFERENCES project_drafts (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_structure_nodes ADD CONSTRAINT FK_F0DD2B9A727ACA70 FOREIGN KEY (parent_id) REFERENCES project_structure_nodes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE projects ADD CONSTRAINT FK_5C93B3A47F8BBFFB FOREIGN KEY (current_draft_id) REFERENCES project_drafts (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE project_invitations DROP FOREIGN KEY FK_EBE8E755166D1F9C'
        );

        $this->addSql(
            'ALTER TABLE project_members DROP FOREIGN KEY FK_D3BEDE9A166D1F9C'
        );

        $this->addSql(
            'ALTER TABLE project_structure_nodes DROP FOREIGN KEY FK_F0DD2B9AE2F3C5D1'
        );

        $this->addSql(
            'ALTER TABLE project_structure_nodes DROP FOREIGN KEY FK_F0DD2B9A727ACA70'
        );

        $this->addSql(
            'ALTER TABLE projects DROP FOREIGN KEY FK_5C93B3A47F8BBFFB'
        );

        // Drop dependent tables before their referenced tables.
        $this->addSql('DROP TABLE project_invitations');
        $this->addSql('DROP TABLE project_members');
        $this->addSql('DROP TABLE project_structure_nodes');
        $this->addSql('DROP TABLE projects');
        $this->addSql('DROP TABLE project_drafts');
        $this->addSql('DROP TABLE project_revision_changes');
        $this->addSql('DROP TABLE project_revisions');
    }
}
