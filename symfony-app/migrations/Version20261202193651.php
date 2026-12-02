<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202193651 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create media table for ticket image attachments';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE media (id INT UNSIGNED AUTO_INCREMENT NOT NULL, storage_key VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, size INT NOT NULL, checksum VARCHAR(64) NOT NULL, width INT NOT NULL, height INT NOT NULL, created_at DATETIME NOT NULL, uploaded_by_id INT UNSIGNED NOT NULL, ticket_id INT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_6A2CA10C111795A5 (storage_key), INDEX IDX_6A2CA10CA2B28FE8 (uploaded_by_id), INDEX IDX_6A2CA10C700047D2 (ticket_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10CA2B28FE8 FOREIGN KEY (uploaded_by_id) REFERENCES users (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10C700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10CA2B28FE8');
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10C700047D2');
        $this->addSql('DROP TABLE media');
    }
}
