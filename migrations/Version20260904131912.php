<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Die Formulierung einer Auffälligkeit, wo eine Art mehr als eine hat.
 *
 * Ein gemeldetes offenes Fenster und ein bloß gemessener Temperaturabfall sind derselbe
 * Vorgang aus zwei Blickwinkeln — aber nicht derselbe Satz. Ohne Fensterkontakt darf kein
 * Fenster im Text stehen; welche Fassung gilt, gehört deshalb zum Datensatz und nicht in
 * eine spätere Herleitung, die den Stand von damals nicht mehr kennt.
 *
 * Leer heißt: die übliche Fassung. Alle bisherigen Zeilen bleiben damit richtig.
 */
final class Version20260904131912 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hält fest, in welcher Fassung eine Auffälligkeit formuliert ist.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_anomaly ADD variant VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_anomaly DROP variant');
    }
}
