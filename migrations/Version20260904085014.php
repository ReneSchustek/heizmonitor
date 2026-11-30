<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Der Stichtag einer Ablesung.
 *
 * Er ist die Voraussetzung jeder Hochrechnung. Ohne ihn ist nicht zu sagen, welchen
 * Teil der Periode ein Zwischenstand abdeckt; eine Hochrechnung, die „heute" unterstellt,
 * während der Stand von vor zwei Monaten ist, liefert eine Zahl, die niemand nachrechnen
 * kann.
 *
 * Leer bleibt er dort, wo der Wert die ganze Periode abdeckt — so kommt er aus einer
 * Abrechnung. Die bestehenden Zeilen sind genau das und bleiben deshalb leer.
 */
final class Version20260904085014 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ergänzt die Ablesung um den Stichtag, auf den sie sich bezieht.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_meter_reading ADD recorded_on DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_meter_reading DROP recorded_on');
    }
}
