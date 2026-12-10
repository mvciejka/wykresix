<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210182405 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE udostepnienie ADD data_zgody DATETIME DEFAULT NULL, ADD data_cofniecia DATETIME DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_udostepnienie_osoby ON udostepnienie (wlasciciel_id, odbiorca_id)');
        $this->addSql('ALTER TABLE uzytkownik DROP measurement_goals');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_udostepnienie_osoby ON udostepnienie');
        $this->addSql('ALTER TABLE udostepnienie DROP data_zgody, DROP data_cofniecia');
        $this->addSql('ALTER TABLE uzytkownik ADD measurement_goals JSON DEFAULT NULL');
    }
}
