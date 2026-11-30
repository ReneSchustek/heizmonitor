<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was für ein Gerät es ist.
 *
 * Abgeleitet aus dem, was es kann, und nicht aus seinem Modellnamen. Ein Modellname ist
 * eine Zeichenkette des Herstellers; er ändert sich mit jeder Baureihe, und eine Liste
 * davon wäre nach dem dritten Gerät veraltet. Was ein Gerät kann, meldet es dagegen selbst.
 *
 * Der Typ ist eine Auskunft für den Benutzer — er sortiert und filtert damit. Entschieden
 * wird an keiner Stelle nach ihm; dafür sind die Fähigkeiten da.
 */
enum DeviceType: string
{
    /** Kann eine Solltemperatur setzen — der Heizkörperregler. */
    case Thermostat = 'thermostat';

    /** Kann schalten. */
    case Switchable = 'switchable';

    /** Misst Strom oder Verbrauch. */
    case Meter = 'meter';

    /** Meldet Messwerte, ohne etwas zu verändern. */
    case Sensor = 'sensor';

    /** Nichts davon — angeboten wird es trotzdem. */
    case Other = 'other';

    /**
     * @param list<Capability> $capabilities
     */
    public static function fromCapabilities(array $capabilities): self
    {
        return match (true) {
            \in_array(Capability::TemperatureWrite, $capabilities, true) => self::Thermostat,
            \in_array(Capability::SwitchWrite, $capabilities, true) => self::Switchable,
            \in_array(Capability::EnergyRead, $capabilities, true) => self::Meter,
            [] !== $capabilities => self::Sensor,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return 'device.type.'.$this->value;
    }
}
