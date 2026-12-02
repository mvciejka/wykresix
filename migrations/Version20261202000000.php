<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adres e-mail konta oraz jednorazowy, wygasający token resetowania hasła.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE uzytkownik ADD email VARCHAR(254) DEFAULT NULL, ADD reset_token_hash VARCHAR(64) DEFAULT NULL, ADD reset_expires_at DATETIME DEFAULT NULL, ADD reset_requested_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9EF01856E7927C74 ON uzytkownik (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9EF01856DC2A7551 ON uzytkownik (reset_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_9EF01856E7927C74 ON uzytkownik');
        $this->addSql('DROP INDEX UNIQ_9EF01856DC2A7551 ON uzytkownik');
        $this->addSql('ALTER TABLE uzytkownik DROP email, DROP reset_token_hash, DROP reset_expires_at, DROP reset_requested_at');
    }
}
