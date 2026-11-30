<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Die Sprache eines Versandwegs.
 *
 * Sie hängt am Weg und nicht am Konto. Ein Empfänger ist eine Adresse oder ein Thema
 * und muss kein Konto dieser Anwendung sein; wer an ein ntfy-Thema schickt, schickt an
 * niemanden, dessen Profil man lesen könnte.
 *
 * Leer heißt: die Vorgabe der Anwendung. Bestehende Wege bleiben deshalb unverändert
 * bei der Sprache, in der sie bisher geschrieben haben — die Spalte entsteht als NULL, und
 * das ist der richtige Wert für jeden Weg, den jemand vor dieser Wanderung eingerichtet hat.
 */
final class Version20260906120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ergänzt den Versandweg um die Sprache seiner Nachrichten.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_notification_channel ADD locale VARCHAR(5) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_notification_channel DROP locale');
    }
}
