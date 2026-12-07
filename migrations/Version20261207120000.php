<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nimmt bereits erkannten Reglern die Fähigkeiten, die ihre Anbindung nie ausführen konnte.
 *
 * Ohne diesen Schritt böte die Steuerung sie bis zum nächsten Geräteabgleich weiter an.
 * Messwerte bleiben unberührt.
 */
final class Version20261207120000 extends AbstractMigration
{
    private const string DEVICES = "SELECT d.id FROM app_smart_home_device d
        JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.provider_kind = 'fritz'";

    private const string CAPABILITIES = "('valve.read'), ('mode.write'), ('comfort.write'), ('saving.write'), ('schedule.write')";

    public function getDescription(): string
    {
        return 'Nicht ausführbare Gerätefähigkeiten entfernen.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM app_device_capability WHERE device_id IN ('.self::DEVICES.')
            AND capability IN (SELECT capability FROM (VALUES '.self::CAPABILITIES.') AS gone (capability))');
    }

    public function down(Schema $schema): void
    {
        // Die Regler sind an ihrer Schreibfähigkeit für den Sollwert zu erkennen.
        $this->addSql('INSERT INTO app_device_capability (device_id, capability)
            SELECT t.device_id, gone.capability
            FROM app_device_capability t CROSS JOIN (VALUES '.self::CAPABILITIES.") AS gone (capability)
            WHERE t.capability = 'temperature.write' AND t.device_id IN (".self::DEVICES.')');
    }
}
