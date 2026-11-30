<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was eine Automation auslöst.
 *
 * Ein Auslöser beschreibt eine Bedingung, kein Ereignis. Der Lauf sieht in seinem Takt
 * nach, ob sie jetzt zutrifft — es gibt keinen Ereignisstrom, an dem etwas hängen bleiben
 * könnte. Damit ist ein verpasster Lauf ein verspäteter Lauf und kein verlorener.
 *
 * Ein Kalender als Auslöser fehlt, weil er eine weitere Anbindung samt Zugangsdaten für
 * einen selten gebrauchten Fall verlangte.
 */
enum AutomationTriggerKind: string
{
    /** Ein fester Zeitpunkt an bestimmten Wochentagen. */
    case Time = 'time';

    case TemperatureAbove = 'temperature_above';
    case TemperatureBelow = 'temperature_below';

    /** Ein laufender Urlaubszeitraum. */
    case Absence = 'absence';

    /** Ein Fensterkontakt meldet offen — nur für Geräte, die das können. */
    case WindowOpen = 'window_open';
    case WindowClosed = 'window_closed';

    case DeviceUnreachable = 'device_unreachable';

    case Sunrise = 'sunrise';
    case Sunset = 'sunset';

    public function label(): string
    {
        return 'automation.trigger.'.$this->value;
    }

    public function help(): string
    {
        return 'automation.trigger_help.'.$this->value;
    }

    /**
     * Ob dieser Auslöser einen Raum braucht.
     */
    public function needsRoom(): bool
    {
        return match ($this) {
            self::TemperatureAbove, self::TemperatureBelow => true,
            default => false,
        };
    }

    /**
     * Ob dieser Auslöser ein Gerät braucht.
     */
    public function needsDevice(): bool
    {
        return match ($this) {
            self::WindowOpen, self::WindowClosed, self::DeviceUnreachable => true,
            default => false,
        };
    }

    /**
     * Ob dieser Auslöser eine Uhrzeit braucht.
     */
    public function needsTime(): bool
    {
        return self::Time === $this;
    }

    /**
     * Ob dieser Auslöser eine Zahl braucht — Grad oder Minuten.
     *
     * Der Sonnenversatz zählt nicht dazu: Ohne Angabe sind null Minuten gemeint, und das ist
     * der Normalfall. Ein Zustand — Fenster, Urlaub — braucht ohnehin keine Zahl.
     */
    public function needsValue(): bool
    {
        return match ($this) {
            self::TemperatureAbove, self::TemperatureBelow, self::DeviceUnreachable => true,
            default => false,
        };
    }

    /**
     * Die Fähigkeit, die ein Gerät für diesen Auslöser mitbringen muss.
     *
     * Ohne Fensterkontakt gibt es keinen Fensterauslöser. Eine Automation, die auf ein
     * Fenster hört, das niemand meldet, löste nie aus — und der Betreiber suchte den Fehler
     * an der falschen Stelle.
     */
    public function requires(): ?Capability
    {
        return match ($this) {
            self::WindowOpen, self::WindowClosed => Capability::WindowRead,
            default => null,
        };
    }

    /**
     * Ob dieser Auslöser den Ort des Objekts braucht.
     */
    public function needsLocation(): bool
    {
        return self::Sunrise === $this || self::Sunset === $this;
    }
}
