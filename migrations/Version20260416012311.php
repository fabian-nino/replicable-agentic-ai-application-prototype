<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260416012311 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE agent_card (id INT AUTO_INCREMENT NOT NULL, identity VARCHAR(255) NOT NULL, service_endpoint VARCHAR(255) NOT NULL, skills JSON NOT NULL, behavior_template VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_BB8F22306A95E9C4 (identity), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE compensation_journal_entry (id INT AUTO_INCREMENT NOT NULL, session_id BINARY(16) NOT NULL, step_id VARCHAR(255) NOT NULL, target_system VARCHAR(100) NOT NULL, action_type VARCHAR(100) NOT NULL, compensator_tool VARCHAR(100) NOT NULL, compensator_payload JSON NOT NULL, metadata JSON NOT NULL, compensation_status VARCHAR(50) NOT NULL, created_at DATETIME NOT NULL, compensated_at DATETIME DEFAULT NULL, failure_reason LONGTEXT DEFAULT NULL, INDEX idx_compensation_session_status (session_id, compensation_status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE evaluation_comparison (id INT AUTO_INCREMENT NOT NULL, comparison_type VARCHAR(50) NOT NULL, compared_executions JSON NOT NULL, metric_name VARCHAR(100) NOT NULL, metric_value VARCHAR(50) NOT NULL, details JSON NOT NULL, evaluation_run_id INT NOT NULL, INDEX IDX_F4D81244E9CCB33 (evaluation_run_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE evaluation_execution (id INT AUTO_INCREMENT NOT NULL, execution_id BINARY(16) NOT NULL, ordinal_position INT NOT NULL, model_slot VARCHAR(25) NOT NULL, session_id BINARY(16) DEFAULT NULL, objective LONGTEXT NOT NULL, workflow VARCHAR(100) NOT NULL, execution_status VARCHAR(50) NOT NULL, user_goal_status VARCHAR(50) DEFAULT NULL, terminal_state JSON NOT NULL, terminal_state_fingerprint VARCHAR(64) NOT NULL, artifact_summary JSON NOT NULL, artifact_fingerprint VARCHAR(64) DEFAULT NULL, shadow_log_count INT NOT NULL, rollback_triggered TINYINT NOT NULL, schema_conformant TINYINT NOT NULL, semantic_conformant TINYINT NOT NULL, started_at DATETIME NOT NULL, completed_at DATETIME DEFAULT NULL, failure_reason LONGTEXT DEFAULT NULL, evaluation_run_id INT NOT NULL, UNIQUE INDEX UNIQ_D0A01CBE57125544 (execution_id), INDEX IDX_D0A01CBE4E9CCB33 (evaluation_run_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE evaluation_run (id INT AUTO_INCREMENT NOT NULL, run_id BINARY(16) NOT NULL, experiment_type VARCHAR(50) NOT NULL, workflow VARCHAR(100) NOT NULL, status VARCHAR(50) NOT NULL, requested_runs INT NOT NULL, completed_runs INT NOT NULL, llm_endpoint VARCHAR(255) NOT NULL, supervisor_model VARCHAR(255) DEFAULT NULL, worker_model VARCHAR(255) DEFAULT NULL, swap_supervisor_model VARCHAR(255) DEFAULT NULL, swap_worker_model VARCHAR(255) DEFAULT NULL, initial_state_fingerprint VARCHAR(64) NOT NULL, summary_metrics JSON NOT NULL, notes LONGTEXT DEFAULT NULL, started_at DATETIME NOT NULL, completed_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_A45844A084E3FEC4 (run_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE global_state (id INT AUTO_INCREMENT NOT NULL, session_id BINARY(16) NOT NULL, executed_tasks JSON NOT NULL, pending_tasks JSON NOT NULL, current_artifacts JSON NOT NULL, is_locked TINYINT NOT NULL, UNIQUE INDEX UNIQ_E796A8B8613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE registered_clients (id INT AUTO_INCREMENT NOT NULL, client_id VARCHAR(255) NOT NULL, tools JSON NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shadow_log_entry (id INT AUTO_INCREMENT NOT NULL, entry_id BINARY(16) NOT NULL, timestamp DATETIME NOT NULL, prompt_payload LONGTEXT NOT NULL, tool_call_json JSON NOT NULL, rag_context LONGTEXT DEFAULT NULL, transition VARCHAR(255) NOT NULL, message LONGTEXT NOT NULL, saga_event VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_60AC1002BA364942 (entry_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_goal (id INT AUTO_INCREMENT NOT NULL, goal_id BINARY(16) NOT NULL, description LONGTEXT NOT NULL, initiator VARCHAR(100) NOT NULL, current_status VARCHAR(50) NOT NULL, UNIQUE INDEX UNIQ_865DA7E7667D1AFE (goal_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE a2a_message_bus (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_96C08B3AFB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE evaluation_comparison ADD CONSTRAINT FK_F4D81244E9CCB33 FOREIGN KEY (evaluation_run_id) REFERENCES evaluation_run (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE evaluation_execution ADD CONSTRAINT FK_D0A01CBE4E9CCB33 FOREIGN KEY (evaluation_run_id) REFERENCES evaluation_run (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE evaluation_comparison DROP FOREIGN KEY FK_F4D81244E9CCB33');
        $this->addSql('ALTER TABLE evaluation_execution DROP FOREIGN KEY FK_D0A01CBE4E9CCB33');
        $this->addSql('DROP TABLE agent_card');
        $this->addSql('DROP TABLE compensation_journal_entry');
        $this->addSql('DROP TABLE evaluation_comparison');
        $this->addSql('DROP TABLE evaluation_execution');
        $this->addSql('DROP TABLE evaluation_run');
        $this->addSql('DROP TABLE global_state');
        $this->addSql('DROP TABLE registered_clients');
        $this->addSql('DROP TABLE shadow_log_entry');
        $this->addSql('DROP TABLE user_goal');
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql('DROP TABLE a2a_message_bus');
    }
}
