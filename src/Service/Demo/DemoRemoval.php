<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\Property;
use App\Repository\PropertyRepository;
use Doctrine\DBAL\Connection;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Entfernt den Demo-Bestand — und nur ihn.
 *
 * Alles hängt am Objekt. Jede Anweisung nennt die Kennung des Demo-Objekts; was einem
 * anderen Objekt gehört, wird von keiner davon berührt. Ein `TRUNCATE` wäre hier das
 * falsche Werkzeug: Es träfe die echten Daten mit.
 *
 * Die Reihenfolge steht ausgeschrieben und nicht im Kopf des Lesers. Die Fremdschlüssel
 * dieser Anwendung stehen auf `RESTRICT`; wer in der falschen Reihenfolge löscht, bekommt
 * einen Fehler statt eines halben Bestands. Dass die Liste vollständig bleibt, prüft die
 * Testreihe: Sie zählt vor dem Anlegen und nach dem Entfernen jede Tabelle nach.
 */
#[WithMonologChannel('demo')]
final readonly class DemoRemoval
{
    /**
     * Die Anweisungen in der Reihenfolge, in der sie laufen müssen — von den Blättern zur
     * Wurzel. Jede kennt genau einen Platzhalter: die Kennung des Objekts.
     */
    private const array STATEMENTS = [
        'DELETE FROM app_measurement WHERE device_id IN (SELECT d.id FROM app_smart_home_device d JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.property_id = :property)',
        'DELETE FROM app_heating_interval WHERE device_id IN (SELECT d.id FROM app_smart_home_device d JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.property_id = :property)',
        'DELETE FROM app_daily_statistic WHERE room_id IN (SELECT id FROM app_room WHERE property_id = :property) OR device_id IN (SELECT d.id FROM app_smart_home_device d JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.property_id = :property)',
        'DELETE FROM app_monthly_statistic WHERE room_id IN (SELECT id FROM app_room WHERE property_id = :property) OR device_id IN (SELECT d.id FROM app_smart_home_device d JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.property_id = :property)',
        'DELETE FROM app_anomaly WHERE property_id = :property',
        'DELETE FROM app_anomaly_rule WHERE property_id = :property',
        'DELETE FROM app_control_command WHERE group_id IN (SELECT id FROM app_control_group WHERE property_id = :property)',
        'DELETE FROM app_control_group WHERE property_id = :property',
        'DELETE FROM app_device_capability WHERE device_id IN (SELECT d.id FROM app_smart_home_device d JOIN app_smart_home_connection c ON c.id = d.connection_id WHERE c.property_id = :property)',
        'DELETE FROM app_device_room_assignment WHERE room_id IN (SELECT id FROM app_room WHERE property_id = :property)',
        'DELETE FROM app_device_history WHERE room_id IN (SELECT id FROM app_room WHERE property_id = :property) OR removed_device_id IN (SELECT id FROM app_meter_device WHERE property_id = :property) OR installed_device_id IN (SELECT id FROM app_meter_device WHERE property_id = :property)',
        'DELETE FROM app_meter_reading WHERE device_id IN (SELECT id FROM app_meter_device WHERE property_id = :property)',
        'DELETE FROM app_meter_device WHERE property_id = :property',
        'DELETE FROM app_forecast_record WHERE room_id IN (SELECT id FROM app_room WHERE property_id = :property)',
        'DELETE FROM app_property_billing WHERE period_id IN (SELECT p.id FROM app_billing_period p JOIN app_unit u ON u.id = p.unit_id WHERE u.property_id = :property)',
        'DELETE FROM app_cost WHERE category_id IN (SELECT id FROM app_cost_category WHERE property_id = :property)',
        'DELETE FROM app_cost_category WHERE property_id = :property',
        'DELETE FROM app_payment WHERE unit_id IN (SELECT id FROM app_unit WHERE property_id = :property)',
        'DELETE FROM app_billing_document_value WHERE document_id IN (SELECT d.id FROM app_billing_document d JOIN app_unit u ON u.id = d.unit_id WHERE u.property_id = :property)',
        'DELETE FROM app_billing_document WHERE unit_id IN (SELECT id FROM app_unit WHERE property_id = :property)',
        'DELETE FROM app_billing_period WHERE unit_id IN (SELECT id FROM app_unit WHERE property_id = :property)',
        'DELETE FROM app_export_job WHERE property_id = :property',
        'DELETE FROM app_webhook_delivery WHERE webhook_id IN (SELECT id FROM app_webhook WHERE property_id = :property)',
        'DELETE FROM app_webhook WHERE property_id = :property',
        'DELETE FROM app_weather_measurement WHERE property_id = :property',
        'DELETE FROM app_smart_home_device WHERE connection_id IN (SELECT id FROM app_smart_home_connection WHERE property_id = :property)',
        'DELETE FROM app_smart_home_connection WHERE property_id = :property',
        'DELETE FROM app_room WHERE property_id = :property',
        'DELETE FROM app_unit WHERE property_id = :property',
        'DELETE FROM app_building WHERE property_id = :property',
        'DELETE FROM app_property WHERE id = :property',
    ];

    public function __construct(
        private Connection $database,
        private PropertyRepository $properties,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ob ein Demo-Bestand vorhanden ist.
     */
    public function exists(): bool
    {
        return [] !== $this->demoProperties();
    }

    /**
     * Entfernt jeden Demo-Bestand.
     *
     * @return int wie viele Zeilen verschwunden sind
     */
    public function remove(): int
    {
        $removed = 0;

        foreach ($this->demoProperties() as $property) {
            $removed += $this->removeOne((int) $property->getId());
        }

        if ($removed > 0) {
            $this->logger->info('Demo-Bestand entfernt: {rows} Zeilen.', ['rows' => $removed]);
        }

        return $removed;
    }

    /**
     * Ein Objekt samt allem, was daran hängt — in einem Zug oder gar nicht.
     */
    private function removeOne(int $property): int
    {
        return (int) $this->database->transactional(function () use ($property): int {
            $removed = 0;

            foreach (self::STATEMENTS as $statement) {
                $removed += (int) $this->database->executeStatement($statement, ['property' => $property]);
            }

            return $removed;
        });
    }

    /**
     * @return list<Property>
     */
    private function demoProperties(): array
    {
        return array_values(array_filter(
            $this->properties->findAll(),
            static fn (Property $property): bool => $property->isDemo(),
        ));
    }
}
