<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was ein Gerät kann.
 *
 * Gemeldet, nicht geraten. Die Fähigkeiten kommen vom Gerät selbst und werden
 * gespeichert; sie werden nicht aus einem Modellnamen abgeleitet. Ein Modellname ändert
 * sich mit jeder Fassung der Firmware, und eine Tabelle „Modell X kann Y" ist am Tag ihrer
 * Aufnahme veraltet.
 *
 * Vor jedem Steuerbefehl wird gefragt. Ein Befehl an ein Gerät, das ihn nicht kennt,
 * ist kein Fehler des Benutzers, sondern einer der Anwendung.
 *
 * Die Namen sind fachlich und nennen keinen Hersteller: `temperature.target` steht für die
 * eingestellte Solltemperatur, wie immer die Schnittstelle des Geräts sie nennt.
 */
enum Capability: string
{
    /** Gemessene Temperatur lesen. */
    case TemperatureRead = 'temperature.read';

    /** Solltemperatur lesen. */
    case TemperatureTarget = 'temperature.target';

    /** Solltemperatur setzen. */
    case TemperatureWrite = 'temperature.write';

    /** Ventilstellung lesen, in Prozent. */
    case ValveRead = 'valve.read';

    /**
     * Heizzustand lesen: ob das Gerät gerade Wärme anfordert.
     *
     * Nicht jede Anlage meldet ihn. Wo es ihn gibt, ist er der stärkste Beleg für ein
     * Heizintervall; sonst wird er aus der Ventilstellung erschlossen.
     */
    case HeatingRead = 'heating.read';

    /**
     * Vorheizen lesen: ob der Regler vor einem Schaltpunkt schon aufheizt. Bis zum Schaltpunkt
     * meldet er den alten Sollwert, die Wärme liefert er trotzdem.
     */
    case PreheatRead = 'preheat.read';

    /** Ladezustand der Batterie lesen. */
    case BatteryRead = 'battery.read';

    /** Offenes Fenster erkennen. */
    case WindowRead = 'window.read';

    /** Betriebsart lesen. */
    case ModeRead = 'mode.read';

    /** Betriebsart setzen. */
    case ModeWrite = 'mode.write';

    /** Komforttemperatur setzen. */
    case ComfortWrite = 'comfort.write';

    /** Absenktemperatur setzen. */
    case SavingWrite = 'saving.write';

    /** Zeitplan setzen. */
    case ScheduleWrite = 'schedule.write';

    /** Urlaubszeitraum setzen. */
    case VacationWrite = 'vacation.write';

    /** Augenblickliche Leistung lesen. */
    case PowerRead = 'power.read';

    /** Verbrauchszähler lesen. */
    case EnergyRead = 'energy.read';

    /** Schalten. */
    case SwitchWrite = 'switch.write';

    /**
     * Ob diese Fähigkeit etwas verändert. Lesende Fähigkeiten brauchen keine Bestätigung,
     * schreibende schon — und sie gehören ins Änderungsprotokoll.
     *
     * `temperature.target` gehört zu den lesenden: Sie liest die eingestellte
     * Solltemperatur. Gesetzt wird sie mit `temperature.write`.
     */
    public function changesSomething(): bool
    {
        return str_ends_with($this->value, '.write');
    }

    /**
     * Der Übersetzungsschlüssel für die Anzeige. Abgeleitet und nicht als zweite Liste
     * gepflegt — eine zweite Liste läuft von der ersten weg.
     */
    public function label(): string
    {
        return 'capability.'.$this->value;
    }

    /**
     * Die Einheit eines gemeldeten Werts, leer bei allem, was keine hat.
     *
     * Sie steht hier und nicht in der Vorlage: Eine Temperatur ist überall dieselbe
     * Temperatur, und eine Einheit, die an jeder Anzeigestelle neu entschieden wird, steht
     * über kurz oder lang an zwei Stellen verschieden.
     */
    public function unit(): string
    {
        return match ($this) {
            self::TemperatureRead, self::TemperatureTarget => '°C',
            self::ValveRead, self::BatteryRead => '%',
            self::PowerRead => 'W',
            self::EnergyRead => 'kWh',
            default => '',
        };
    }

    /**
     * Wie genau der Wert angezeigt wird. Ein Ventil auf 37,4 Prozent behauptet eine
     * Genauigkeit, die kein Stellantrieb hat.
     */
    public function decimals(): int
    {
        return match ($this) {
            self::TemperatureRead, self::TemperatureTarget, self::PowerRead, self::EnergyRead => 1,
            default => 0,
        };
    }
}
