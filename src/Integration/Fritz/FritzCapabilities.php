<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Enum\Capability;

/**
 * Die Abbildung der gemeldeten Gerätemerkmale auf Fähigkeiten.
 *
 * Die Zuordnung steht an einer Stelle und als Tabelle. In Bedingungen verstreut wäre sie
 * bald nicht mehr zu überblicken, und eine Korrektur müsste an mehreren Stellen zugleich
 * geschehen. So ist es eine Zeile.
 *
 * Die Box meldet ihre Merkmale als Bitmaske. Die Zuordnung folgt der Beschreibung der
 * AHA-Schnittstelle; sie gehört an einer echten Box gegengeprüft, sobald eine erreichbar
 * ist — eine falsch zugeordnete Fähigkeit führt sonst zu einem Steuerbefehl, den das Gerät
 * nicht kennt.
 *
 * Genannt wird nur, was die Anbindung auch liefert oder ausführt. Ventilstellung, Betriebsart
 * setzen, Komfort- und Absenktemperatur und Wochenplan gibt es über sie nicht; sie anzubieten
 * ergäbe Befehle, die an jedem Gerät scheitern.
 *
 * Was die Maske sonst noch meldet, wird nicht verworfen, sondern als unbekannt verzeichnet:
 * Ein neues Gerätemodell darf keinen Programmierschritt erzwingen.
 */
final class FritzCapabilities
{
    /**
     * Bit der Maske => was das Gerät damit kann.
     *
     * @var array<int, list<Capability>>
     */
    private const array BY_BIT = [
        // Heizkörperregler
        64 => [
            Capability::TemperatureTarget,
            Capability::TemperatureWrite,
            Capability::PreheatRead,
            Capability::BatteryRead,
            Capability::WindowRead,
            Capability::ModeRead,
            Capability::VacationWrite,
        ],
        // Energiemessgerät
        128 => [Capability::PowerRead, Capability::EnergyRead],
        // Temperatursensor
        256 => [Capability::TemperatureRead],
        // Schaltsteckdose
        512 => [Capability::SwitchWrite],
    ];

    /**
     * Bits, die die Anwendung kennt, aber (noch) nicht in Fähigkeiten übersetzt. Sie
     * werden als unbekannt geführt, damit sichtbar bleibt, dass das Gerät mehr kann.
     *
     * @var array<int, string>
     */
    private const array KNOWN_UNSUPPORTED = [
        4 => 'light',
        16 => 'alarm.read',
        32 => 'button.read',
        1024 => 'repeater',
        2048 => 'microphone',
        // An einer echten Box melden nur die Geräte mit Feuchtewert die Bits 20 und 21, und
        // immer beide. Bit 15 trägt dort die Steckdose, die keine Feuchte misst.
        1048576 => 'humidity.read',
    ];

    /** Der Gerätetyp einer Einheit, die ein Tür- oder Fensterkontakt ist. */
    public const int WINDOW_CONTACT_UNIT = 514;

    /** Alarmmelder: Erst der Gerätetyp sagt, ob es ein Fenster ist. */
    private const int ALARM = 16;

    /**
     * Ob die Einheit ein Fensterkontakt ist. Bit 4 allein heißt Alarm, nicht Fenster.
     */
    public function isWindowContact(int $mask, ?int $unitType): bool
    {
        return 0 !== ($mask & self::ALARM) && self::WINDOW_CONTACT_UNIT === $unitType;
    }

    /**
     * @return list<Capability>
     */
    public function capabilitiesOf(int $mask, ?int $unitType = null): array
    {
        // Die Batterie meldet beim Kontakt das zugehörige Gerät; die Anbindung führt beides zusammen.
        $capabilities = $this->isWindowContact($mask, $unitType) ? [Capability::WindowRead, Capability::BatteryRead] : [];

        foreach (self::BY_BIT as $bit => $granted) {
            if (0 !== ($mask & $bit)) {
                $capabilities = [...$capabilities, ...$granted];
            }
        }

        return array_values(array_unique($capabilities, \SORT_REGULAR));
    }

    /**
     * Was das Gerät sonst noch meldet.
     *
     * @return list<string>
     */
    public function unsupportedOf(int $mask, ?int $unitType = null): array
    {
        $unsupported = [];
        $contact = $this->isWindowContact($mask, $unitType);

        foreach (self::KNOWN_UNSUPPORTED as $bit => $name) {
            if (0 !== ($mask & $bit) && !($contact && self::ALARM === $bit)) {
                $unsupported[] = $name;
            }
        }

        return $unsupported;
    }
}
