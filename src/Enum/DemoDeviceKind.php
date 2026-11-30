<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was für ein Gerät im Demo-Bestand hängt.
 *
 * Die Art entscheidet, welche Reihe erzeugt wird: Ein Thermostat schreibt Temperatur und
 * Ventil, eine Steckdose Leistung und Zählerstand, ein Fensterkontakt nur den Wechsel.
 */
enum DemoDeviceKind
{
    case Thermostat;
    case Socket;
    case WindowContact;
}
