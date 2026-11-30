<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was gemessen wurde.
 *
 * Eine eigene Aufzählung neben `Capability`. Eine Fähigkeit sagt, was ein Gerät kann —
 * auch schreibend; eine Metrik sagt, was in einer Zeitreihe steht. Die beiden fallen
 * größtenteils zusammen und laufen auseinander, sobald ein Wert aus zwei Fähigkeiten
 * entsteht.
 *
 * Der Name ist kurz: Er steht bei fünf Minuten Takt und zwanzig Geräten millionenfach in
 * der Tabelle.
 */
enum MeasurementMetric: string
{
    /** Gemessene Temperatur in Grad Celsius. */
    case Temperature = 'temperature';

    /** Eingestellte Solltemperatur in Grad Celsius. */
    case Target = 'target';

    /** Ventilstellung in Prozent. */
    case Valve = 'valve';

    /** Heizzustand: 1, wenn das Gerät Wärme anfordert, sonst 0. */
    case Heating = 'heating';

    /** Vorheizen vor einem Schaltpunkt: 1, solange der Regler vorheizt, sonst 0. */
    case Preheat = 'preheat';

    /** Ladezustand der Batterie in Prozent. */
    case Battery = 'battery';

    /** Fenster offen: 1 für offen, 0 für geschlossen. */
    case Window = 'window';

    /** Betriebsart als Kennzahl aus `OperatingMode`. */
    case Mode = 'mode';

    /** Augenblickliche Leistung in Watt. */
    case Power = 'power';

    /** Zählerstand in Kilowattstunden. */
    case Energy = 'energy';

    /**
     * Die Metrik zu einer gelesenen Fähigkeit. `null` heißt: Diese Fähigkeit ergibt keine
     * Zeitreihe — eine schreibende etwa, oder eine, die die Anwendung noch nicht führt.
     */
    public static function fromCapability(Capability $capability): ?self
    {
        return match ($capability) {
            Capability::TemperatureRead => self::Temperature,
            Capability::TemperatureTarget => self::Target,
            Capability::ValveRead => self::Valve,
            Capability::HeatingRead => self::Heating,
            Capability::PreheatRead => self::Preheat,
            Capability::BatteryRead => self::Battery,
            Capability::WindowRead => self::Window,
            Capability::ModeRead => self::Mode,
            Capability::PowerRead => self::Power,
            Capability::EnergyRead => self::Energy,
            default => null,
        };
    }

    public function label(): string
    {
        return 'metric.'.$this->value;
    }

    public function unit(): string
    {
        return match ($this) {
            self::Temperature, self::Target => '°C',
            self::Valve, self::Battery => '%',
            self::Power => 'W',
            self::Energy => 'kWh',
            self::Window, self::Mode, self::Heating, self::Preheat => '',
        };
    }

    /**
     * Nachkommastellen der Anzeige. Ein Ventil auf 37,4 Prozent behauptet eine Genauigkeit,
     * die kein Stellantrieb hat.
     */
    public function decimals(): int
    {
        return match ($this) {
            self::Temperature, self::Target, self::Power, self::Energy => 1,
            default => 0,
        };
    }

    /**
     * Ob der gespeicherte Wert eine Zahl meint oder eine Kennzahl für etwas anderes.
     * Fensterzustand und Betriebsart stehen als Zahl in der Tabelle, sind aber keine.
     */
    public function isNumeric(): bool
    {
        return !\in_array($this, [self::Window, self::Mode, self::Heating, self::Preheat], true);
    }

    /**
     * Ob der Wert bis zur nächsten Meldung gilt oder nur für seinen Augenblick.
     *
     * Eine eingestellte Solltemperatur gilt weiter, eine gemessene nicht. Zwischen zwei
     * Sollwerten wurde nichts verstellt; zwischen zwei Messungen ist die Temperatur
     * gewandert. Im Verlauf ist der erste Fall eine Treppe und der zweite eine Kurve — eine
     * Gerade zwischen zwei Sollwerten behauptete ein langsames Drehen am Regler.
     */
    public function holdsValue(): bool
    {
        return match ($this) {
            self::Target, self::Window, self::Mode, self::Heating, self::Preheat => true,
            self::Temperature, self::Valve, self::Battery, self::Power, self::Energy => false,
        };
    }
}
