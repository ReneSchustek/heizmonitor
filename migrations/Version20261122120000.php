<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Wie gut ein Gerät die Raumtemperatur misst.
 *
 * Leer heißt: wie die Geräteart. Der Bestand braucht deshalb keine Daten, und ein später
 * erkanntes Gerät ist ohne Zutun richtig eingeordnet.
 */
final class Version20261122120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rang eines Geräts für die Raumtemperatur.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_smart_home_device ADD temperature_source SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_smart_home_device DROP temperature_source');
    }
}
