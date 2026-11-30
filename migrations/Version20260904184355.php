<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Die Marke am Objekt, die den Demo-Bestand vom echten trennt.
 *
 * Sie hängt am Objekt und nicht an einer Einstellung: Eine Installation kann beides
 * enthalten, und ohne die Marke ließe sich das eine nicht ohne das andere entfernen.
 *
 * Vorhandene Objekte sind echte Objekte — der Vorgabewert ist deshalb `false`. Er bleibt
 * auch nach der Wanderung stehen, damit ein Einfügen ohne diese Spalte weiterhin gelingt.
 */
final class Version20260904184355 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Kennzeichnet Objekte des Demo-Bestands.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_property ADD demo BOOLEAN DEFAULT FALSE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_property DROP demo');
    }
}
