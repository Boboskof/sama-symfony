<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251126150235 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE exercise_answers (id UUID NOT NULL, submission_id UUID NOT NULL, question_id UUID NOT NULL, answer JSON DEFAULT NULL, auto_score NUMERIC(5, 2) DEFAULT \'0\' NOT NULL, trainer_comment TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_8AC53143E1FD4933 ON exercise_answers (submission_id)');
        $this->addSql('CREATE INDEX IDX_8AC531431E27F6BF ON exercise_answers (question_id)');
        $this->addSql('COMMENT ON COLUMN exercise_answers.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_answers.submission_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_answers.question_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE exercise_assignments (id UUID NOT NULL, exercise_id UUID NOT NULL, stagiaire_id UUID DEFAULT NULL, assigned_by_id UUID NOT NULL, status VARCHAR(50) NOT NULL, due_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_7D784059E934951A ON exercise_assignments (exercise_id)');
        $this->addSql('CREATE INDEX IDX_7D784059BBA93DD6 ON exercise_assignments (stagiaire_id)');
        $this->addSql('CREATE INDEX IDX_7D7840596E6F1246 ON exercise_assignments (assigned_by_id)');
        $this->addSql('COMMENT ON COLUMN exercise_assignments.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_assignments.exercise_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_assignments.stagiaire_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_assignments.assigned_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_assignments.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE exercise_questions (id UUID NOT NULL, exercise_id UUID NOT NULL, position INT NOT NULL, type VARCHAR(50) NOT NULL, prompt TEXT NOT NULL, config JSON DEFAULT NULL, max_score NUMERIC(5, 2) DEFAULT \'1\' NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_240B523FE934951A ON exercise_questions (exercise_id)');
        $this->addSql('COMMENT ON COLUMN exercise_questions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_questions.exercise_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE exercise_submissions (id UUID NOT NULL, assignment_id UUID NOT NULL, validated_by_id UUID DEFAULT NULL, submitted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, auto_score NUMERIC(5, 2) DEFAULT \'0\' NOT NULL, max_score NUMERIC(5, 2) DEFAULT \'0\' NOT NULL, final_score NUMERIC(5, 2) DEFAULT NULL, trainer_feedback TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_72937973D19302F8 ON exercise_submissions (assignment_id)');
        $this->addSql('CREATE INDEX IDX_72937973C69DE5E5 ON exercise_submissions (validated_by_id)');
        $this->addSql('COMMENT ON COLUMN exercise_submissions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_submissions.assignment_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_submissions.validated_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_submissions.submitted_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE exercise_templates (id UUID NOT NULL, created_by_id UUID NOT NULL, title VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, type VARCHAR(50) NOT NULL, difficulty SMALLINT DEFAULT 1 NOT NULL, estimated_duration_minutes SMALLINT DEFAULT NULL, ccp_code VARCHAR(50) DEFAULT NULL, competences JSON DEFAULT NULL, is_published BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_C1FF7B64B03A8386 ON exercise_templates (created_by_id)');
        $this->addSql('COMMENT ON COLUMN exercise_templates.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_templates.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN exercise_templates.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE exercise_answers ADD CONSTRAINT FK_8AC53143E1FD4933 FOREIGN KEY (submission_id) REFERENCES exercise_submissions (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_answers ADD CONSTRAINT FK_8AC531431E27F6BF FOREIGN KEY (question_id) REFERENCES exercise_questions (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_assignments ADD CONSTRAINT FK_7D784059E934951A FOREIGN KEY (exercise_id) REFERENCES exercise_templates (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_assignments ADD CONSTRAINT FK_7D784059BBA93DD6 FOREIGN KEY (stagiaire_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_assignments ADD CONSTRAINT FK_7D7840596E6F1246 FOREIGN KEY (assigned_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_questions ADD CONSTRAINT FK_240B523FE934951A FOREIGN KEY (exercise_id) REFERENCES exercise_templates (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_submissions ADD CONSTRAINT FK_72937973D19302F8 FOREIGN KEY (assignment_id) REFERENCES exercise_assignments (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_submissions ADD CONSTRAINT FK_72937973C69DE5E5 FOREIGN KEY (validated_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE exercise_templates ADD CONSTRAINT FK_C1FF7B64B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('DROP INDEX uniq_patients_telephone');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE exercise_answers DROP CONSTRAINT FK_8AC53143E1FD4933');
        $this->addSql('ALTER TABLE exercise_answers DROP CONSTRAINT FK_8AC531431E27F6BF');
        $this->addSql('ALTER TABLE exercise_assignments DROP CONSTRAINT FK_7D784059E934951A');
        $this->addSql('ALTER TABLE exercise_assignments DROP CONSTRAINT FK_7D784059BBA93DD6');
        $this->addSql('ALTER TABLE exercise_assignments DROP CONSTRAINT FK_7D7840596E6F1246');
        $this->addSql('ALTER TABLE exercise_questions DROP CONSTRAINT FK_240B523FE934951A');
        $this->addSql('ALTER TABLE exercise_submissions DROP CONSTRAINT FK_72937973D19302F8');
        $this->addSql('ALTER TABLE exercise_submissions DROP CONSTRAINT FK_72937973C69DE5E5');
        $this->addSql('ALTER TABLE exercise_templates DROP CONSTRAINT FK_C1FF7B64B03A8386');
        $this->addSql('DROP TABLE exercise_answers');
        $this->addSql('DROP TABLE exercise_assignments');
        $this->addSql('DROP TABLE exercise_questions');
        $this->addSql('DROP TABLE exercise_submissions');
        $this->addSql('DROP TABLE exercise_templates');
        $this->addSql('CREATE UNIQUE INDEX uniq_patients_telephone ON patients (telephone) WHERE (telephone IS NOT NULL)');
    }
}
