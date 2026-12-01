<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201145249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the MediaLink domain schema and enforce documented MySQL checks.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE account (id BIGINT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, password_hash VARCHAR(255) NOT NULL, roles JSON NOT NULL, is_active TINYINT NOT NULL, UNIQUE INDEX UNIQ_7D3656A4E7927C74 (email), INDEX idx_account_active (is_active), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE branch (id BIGINT AUTO_INCREMENT NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(120) NOT NULL, address VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_BB861B1F77153098 (code), INDEX idx_branch_name (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributor (id BIGINT AUTO_INCREMENT NOT NULL, display_name VARCHAR(180) NOT NULL, INDEX idx_contributor_display_name (display_name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id BIGINT AUTO_INCREMENT NOT NULL, inventory_code VARCHAR(64) NOT NULL, `condition` VARCHAR(10) NOT NULL, edition_id BIGINT NOT NULL, branch_id BIGINT NOT NULL, UNIQUE INDEX UNIQ_4DBABB823DB3FFB6 (inventory_code), INDEX idx_copy_edition_condition (edition_id, `condition`), INDEX idx_copy_branch_condition (branch_id, `condition`), INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB82DCD6CC49 (branch_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id BIGINT AUTO_INCREMENT NOT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(180) DEFAULT NULL, publication_year SMALLINT DEFAULT NULL, format VARCHAR(10) NOT NULL, cover_url VARCHAR(500) DEFAULT NULL, work_id BIGINT NOT NULL, INDEX idx_edition_work (work_id), UNIQUE INDEX uniq_edition_isbn (isbn), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_credit (id BIGINT AUTO_INCREMENT NOT NULL, role VARCHAR(12) NOT NULL, display_order SMALLINT NOT NULL, edition_id BIGINT NOT NULL, contributor_id BIGINT NOT NULL, INDEX idx_edition_credit_edition (edition_id), INDEX idx_edition_credit_contributor (contributor_id), UNIQUE INDEX uniq_edition_credit_role (edition_id, contributor_id, role), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id BIGINT AUTO_INCREMENT NOT NULL, status VARCHAR(10) NOT NULL, borrowed_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, lost_at DATETIME DEFAULT NULL, renewal_count INT DEFAULT 0 NOT NULL, copy_id BIGINT NOT NULL, member_profile_id BIGINT NOT NULL, INDEX idx_loan_copy_status (copy_id, status), INDEX idx_loan_member_status (member_profile_id, status), INDEX idx_loan_due_status (due_at, status), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D0327B40C51 (member_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE member_profile (id BIGINT AUTO_INCREMENT NOT NULL, member_number VARCHAR(32) NOT NULL, account_id BIGINT NOT NULL, subscription_plan_id BIGINT NOT NULL, UNIQUE INDEX UNIQ_3EA31D9BB2469D67 (member_number), UNIQUE INDEX UNIQ_3EA31D9B9B6B5FBA (account_id), INDEX idx_member_profile_plan (subscription_plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE penalty (id BIGINT AUTO_INCREMENT NOT NULL, amount NUMERIC(8, 2) NOT NULL, assessed_at DATETIME NOT NULL, loan_id BIGINT NOT NULL, UNIQUE INDEX UNIQ_AFE28FD8CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id BIGINT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, hold_until DATETIME DEFAULT NULL, edition_id BIGINT NOT NULL, member_profile_id BIGINT NOT NULL, pickup_branch_id BIGINT NOT NULL, assigned_copy_id BIGINT DEFAULT NULL, INDEX idx_reservation_edition_queue (edition_id, status, created_at, id), INDEX idx_reservation_member_status (member_profile_id, status), INDEX idx_reservation_pickup_status (pickup_branch_id, status), UNIQUE INDEX uniq_reservation_assigned_copy (assigned_copy_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C8495527B40C51 (member_profile_id), INDEX IDX_42C849552E1CC4FA (pickup_branch_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription_plan (id BIGINT AUTO_INCREMENT NOT NULL, code VARCHAR(32) NOT NULL, name VARCHAR(100) NOT NULL, max_active_loans INT NOT NULL, loan_duration_days INT NOT NULL, UNIQUE INDEX UNIQ_EA664B6377153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id BIGINT AUTO_INCREMENT NOT NULL, status VARCHAR(12) NOT NULL, started_at DATETIME NOT NULL, received_at DATETIME DEFAULT NULL, copy_id BIGINT NOT NULL, source_branch_id BIGINT NOT NULL, destination_branch_id BIGINT NOT NULL, INDEX idx_transfer_copy_status (copy_id, status), INDEX idx_transfer_destination_status (destination_branch_id, status), INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C0B4485F87 (source_branch_id), INDEX IDX_4034A3C08D567CB3 (destination_branch_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id BIGINT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, INDEX idx_work_title (title), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work_author (id BIGINT AUTO_INCREMENT NOT NULL, display_order SMALLINT NOT NULL, work_id BIGINT NOT NULL, contributor_id BIGINT NOT NULL, INDEX idx_work_author_work (work_id), INDEX idx_work_author_contributor (contributor_id), UNIQUE INDEX uniq_work_author_pair (work_id, contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB82DCD6CC49 FOREIGN KEY (branch_id) REFERENCES branch (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition_credit ADD CONSTRAINT FK_FF58DAE674281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition_credit ADD CONSTRAINT FK_FF58DAE67A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D0327B40C51 FOREIGN KEY (member_profile_id) REFERENCES member_profile (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE member_profile ADD CONSTRAINT FK_3EA31D9B9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE member_profile ADD CONSTRAINT FK_3EA31D9B9B8CE200 FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE penalty ADD CONSTRAINT FK_AFE28FD8CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495527B40C51 FOREIGN KEY (member_profile_id) REFERENCES member_profile (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849552E1CC4FA FOREIGN KEY (pickup_branch_id) REFERENCES branch (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955A2ED9FFD FOREIGN KEY (assigned_copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0B4485F87 FOREIGN KEY (source_branch_id) REFERENCES branch (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C08D567CB3 FOREIGN KEY (destination_branch_id) REFERENCES branch (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE work_author ADD CONSTRAINT FK_16561EEABB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE work_author ADD CONSTRAINT FK_16561EEA7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql("ALTER TABLE subscription_plan ADD CONSTRAINT chk_plan_max_loans_positive CHECK (max_active_loans > 0)");
        $this->addSql("ALTER TABLE subscription_plan ADD CONSTRAINT chk_plan_loan_duration_positive CHECK (loan_duration_days > 0)");
        $this->addSql("ALTER TABLE work_author ADD CONSTRAINT chk_work_author_order_nonnegative CHECK (display_order >= 0)");
        $this->addSql("ALTER TABLE edition_credit ADD CONSTRAINT chk_edition_credit_order_nonnegative CHECK (display_order >= 0)");
        $this->addSql("ALTER TABLE edition ADD CONSTRAINT chk_edition_format_valid CHECK (format IN ('BOOK', 'COMIC', 'DVD'))");
        $this->addSql("ALTER TABLE edition_credit ADD CONSTRAINT chk_edition_credit_role_valid CHECK (role IN ('TRANSLATOR', 'ILLUSTRATOR'))");
        $this->addSql("ALTER TABLE copy ADD CONSTRAINT chk_copy_condition_valid CHECK (`condition` IN ('GOOD', 'DAMAGED', 'LOST'))");
        $this->addSql("ALTER TABLE loan ADD CONSTRAINT chk_loan_status_valid CHECK (status IN ('ACTIVE', 'RETURNED', 'LOST'))");
        $this->addSql("ALTER TABLE loan ADD CONSTRAINT chk_loan_renewal_nonnegative CHECK (renewal_count >= 0)");
        $this->addSql("ALTER TABLE loan ADD CONSTRAINT chk_loan_due_after_borrowed CHECK (due_at > borrowed_at)");
        $this->addSql("ALTER TABLE loan ADD CONSTRAINT chk_loan_lifecycle_dates CHECK ((status = 'ACTIVE' AND returned_at IS NULL AND lost_at IS NULL) OR (status = 'RETURNED' AND returned_at IS NOT NULL AND lost_at IS NULL AND returned_at >= borrowed_at) OR (status = 'LOST' AND lost_at IS NOT NULL AND returned_at IS NULL AND lost_at >= borrowed_at))");
        $this->addSql("ALTER TABLE reservation ADD CONSTRAINT chk_reservation_status_valid CHECK (status IN ('WAITING', 'IN_TRANSIT', 'READY_FOR_PICKUP', 'FULFILLED', 'CANCELLED', 'EXPIRED'))");
        $this->addSql("ALTER TABLE reservation ADD CONSTRAINT chk_reservation_lifecycle CHECK ((status = 'WAITING' AND assigned_copy_id IS NULL AND ready_at IS NULL AND hold_until IS NULL) OR (status = 'IN_TRANSIT' AND assigned_copy_id IS NOT NULL AND ready_at IS NULL AND hold_until IS NULL) OR (status = 'READY_FOR_PICKUP' AND assigned_copy_id IS NOT NULL AND ready_at IS NOT NULL AND hold_until IS NOT NULL AND hold_until > ready_at) OR (status IN ('FULFILLED', 'CANCELLED', 'EXPIRED') AND assigned_copy_id IS NULL AND ((ready_at IS NULL AND hold_until IS NULL) OR (ready_at IS NOT NULL AND hold_until IS NOT NULL AND hold_until > ready_at))))");
        $this->addSql("ALTER TABLE transfer ADD CONSTRAINT chk_transfer_status_valid CHECK (status IN ('IN_TRANSIT', 'RECEIVED', 'CANCELLED'))");
        $this->addSql("ALTER TABLE transfer ADD CONSTRAINT chk_transfer_branches_differ CHECK (source_branch_id <> destination_branch_id)");
        $this->addSql("ALTER TABLE transfer ADD CONSTRAINT chk_transfer_lifecycle CHECK ((status = 'IN_TRANSIT' AND received_at IS NULL) OR (status = 'RECEIVED' AND received_at IS NOT NULL AND received_at >= started_at) OR (status = 'CANCELLED' AND received_at IS NULL))");
        $this->addSql("ALTER TABLE penalty ADD CONSTRAINT chk_penalty_amount_positive CHECK (amount > 0)");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB82DCD6CC49');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition_credit DROP FOREIGN KEY FK_FF58DAE674281A5E');
        $this->addSql('ALTER TABLE edition_credit DROP FOREIGN KEY FK_FF58DAE67A19A357');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D0327B40C51');
        $this->addSql('ALTER TABLE member_profile DROP FOREIGN KEY FK_3EA31D9B9B6B5FBA');
        $this->addSql('ALTER TABLE member_profile DROP FOREIGN KEY FK_3EA31D9B9B8CE200');
        $this->addSql('ALTER TABLE penalty DROP FOREIGN KEY FK_AFE28FD8CE73868F');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495527B40C51');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849552E1CC4FA');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955A2ED9FFD');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0B4485F87');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C08D567CB3');
        $this->addSql('ALTER TABLE work_author DROP FOREIGN KEY FK_16561EEABB3453DB');
        $this->addSql('ALTER TABLE work_author DROP FOREIGN KEY FK_16561EEA7A19A357');
        $this->addSql('DROP TABLE account');
        $this->addSql('DROP TABLE branch');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_credit');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE member_profile');
        $this->addSql('DROP TABLE penalty');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE subscription_plan');
        $this->addSql('DROP TABLE transfer');
        $this->addSql('DROP TABLE work');
        $this->addSql('DROP TABLE work_author');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
