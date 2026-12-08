<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wartości referencyjne tętna i ciśnienia zapisane przy koncie.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE uzytkownik ADD referencja_tetna INT DEFAULT 75 NOT NULL, ADD referencja_skurczowa INT DEFAULT 120 NOT NULL, ADD referencja_rozkurczowa INT DEFAULT 80 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE uzytkownik DROP referencja_tetna, DROP referencja_skurczowa, DROP referencja_rozkurczowa');
    }
}
