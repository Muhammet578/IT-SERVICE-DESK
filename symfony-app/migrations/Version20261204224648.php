<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204224648 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ticket_service_items (id INT UNSIGNED AUTO_INCREMENT NOT NULL, service_name VARCHAR(150) NOT NULL, quantity INT NOT NULL, unit_price INT NOT NULL, unit_cost INT NOT NULL, ticket_id INT UNSIGNED NOT NULL, service_id INT UNSIGNED NOT NULL, INDEX IDX_9A8A836700047D2 (ticket_id), INDEX IDX_9A8A836ED5CA9E6 (service_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ticket_service_items ADD CONSTRAINT FK_9A8A836700047D2 FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_service_items ADD CONSTRAINT FK_9A8A836ED5CA9E6 FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE tickets ADD type VARCHAR(20) DEFAULT \'INTERNAL\' NOT NULL, ADD discount_percent INT DEFAULT 0 NOT NULL, ADD customer_id INT UNSIGNED DEFAULT NULL');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT FK_54469DF49395C3F3 FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_54469DF49395C3F3 ON tickets (customer_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ticket_service_items DROP FOREIGN KEY FK_9A8A836700047D2');
        $this->addSql('ALTER TABLE ticket_service_items DROP FOREIGN KEY FK_9A8A836ED5CA9E6');
        $this->addSql('DROP TABLE ticket_service_items');
        $this->addSql('ALTER TABLE tickets DROP FOREIGN KEY FK_54469DF49395C3F3');
        $this->addSql('DROP INDEX IDX_54469DF49395C3F3 ON tickets');
        $this->addSql('ALTER TABLE tickets DROP type, DROP discount_percent, DROP customer_id');
    }
}
