<?php
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261207230000 extends AbstractMigration
{
    public function up(Schema $schema): void { $this->addSql('ALTER TABLE uzytkownik ADD measurement_goals JSON DEFAULT NULL'); }
    public function down(Schema $schema): void { $this->addSql('ALTER TABLE uzytkownik DROP measurement_goals'); }
}
