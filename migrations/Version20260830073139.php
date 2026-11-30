<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ergänzt die Benutzertabelle um den zweiten Faktor.
 *
 * `totp_secret` und `email_auth_code` stehen verschlüsselt in der Spalte, `backup_codes`
 * enthält ausschließlich Hashes — deshalb TEXT und nicht eine knapp bemessene Länge: Der
 * Geheimtext ist länger als das Geheimnis.
 *
 * Die beiden Pflichtspalten entstehen mit Vorgabewert und verlieren ihn gleich wieder.
 * Ohne den Vorgabewert scheiterte die Migration an jeder Zeile, die es schon gibt; bliebe
 * er stehen, liefe das Schema von der Abbildung weg.
 */
final class Version20260830073139 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Zweiter Faktor: Zeitcode, Ersatzcodes und E-Mail-Rückfallebene';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD totp_secret TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD email_auth_code TEXT DEFAULT NULL');

        $this->addSql("ALTER TABLE app_user ADD backup_codes JSON NOT NULL DEFAULT '[]'");
        $this->addSql('ALTER TABLE app_user ALTER COLUMN backup_codes DROP DEFAULT');

        $this->addSql('ALTER TABLE app_user ADD email_auth_enabled BOOLEAN NOT NULL DEFAULT FALSE');
        $this->addSql('ALTER TABLE app_user ALTER COLUMN email_auth_enabled DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP totp_secret');
        $this->addSql('ALTER TABLE app_user DROP backup_codes');
        $this->addSql('ALTER TABLE app_user DROP email_auth_enabled');
        $this->addSql('ALTER TABLE app_user DROP email_auth_code');
    }
}
