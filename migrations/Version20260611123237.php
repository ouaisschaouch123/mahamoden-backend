<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260611123237 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE newsletter_subscriber ADD user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE newsletter_subscriber ADD CONSTRAINT FK_401562C3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_401562C3A76ED395 ON newsletter_subscriber (user_id)');
        $this->addSql('ALTER TABLE user DROP FOREIGN KEY `FK_8D93D649CFBE00A7`');
        $this->addSql('DROP INDEX UNIQ_8D93D649CFBE00A7 ON user');
        $this->addSql('ALTER TABLE user DROP newsletter_subscriber_id');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE newsletter_subscriber DROP FOREIGN KEY FK_401562C3A76ED395');
        $this->addSql('DROP INDEX UNIQ_401562C3A76ED395 ON newsletter_subscriber');
        $this->addSql('ALTER TABLE newsletter_subscriber DROP user_id');
        $this->addSql('ALTER TABLE user ADD newsletter_subscriber_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD CONSTRAINT `FK_8D93D649CFBE00A7` FOREIGN KEY (newsletter_subscriber_id) REFERENCES newsletter_subscriber (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649CFBE00A7 ON user (newsletter_subscriber_id)');
    }
}
