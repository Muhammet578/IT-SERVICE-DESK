<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204230619 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ticket_status_history (id INT UNSIGNED AUTO_INCREMENT NOT NULL, old_status VARCHAR(100) NOT NULL, new_status VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, ticket_id INT UNSIGNED NOT NULL, changed_by_id INT UNSIGNED DEFAULT NULL, INDEX IDX_D6921C0D700047D2 (ticket_id), INDEX IDX_D6921C0D828AD0A0 (changed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ticket_work_logs (id INT UNSIGNED AUTO_INCREMENT NOT NULL, description LONGTEXT NOT NULL, duration_minutes INT NOT NULL, created_at DATETIME NOT NULL, ticket_id INT UNSIGNED NOT NULL, technician_id INT UNSIGNED DEFAULT NULL, INDEX IDX_9376AD2E700047D2 (ticket_id), INDEX IDX_9376AD2EE6C5D496 (technician_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_status_history ADD CONSTRAINT FK_D6921C0D700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_status_history ADD CONSTRAINT FK_D6921C0D828AD0A0 FOREIGN KEY (changed_by_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ticket_work_logs ADD CONSTRAINT FK_9376AD2E700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_work_logs ADD CONSTRAINT FK_9376AD2EE6C5D496 FOREIGN KEY (technician_id) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ticket_status_history DROP FOREIGN KEY FK_D6921C0D700047D2');
        $this->addSql('ALTER TABLE ticket_status_history DROP FOREIGN KEY FK_D6921C0D828AD0A0');
        $this->addSql('ALTER TABLE ticket_work_logs DROP FOREIGN KEY FK_9376AD2E700047D2');
        $this->addSql('ALTER TABLE ticket_work_logs DROP FOREIGN KEY FK_9376AD2EE6C5D496');
        $this->addSql('DROP TABLE ticket_status_history');
        $this->addSql('DROP TABLE ticket_work_logs');
    }
}
