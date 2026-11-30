<?php

declare(strict_types=1);

namespace App\Service;

use App\ValueObject\PlannedTarget;
use App\ValueObject\TemperatureRange;

/**
 * Rechnet aus, was aus einer Solltemperatur werden soll.
 *
 * Ohne Datenbank und ohne Anlage: Zahlen gehen hinein, Zahlen kommen heraus. Deshalb lässt
 * sich die Rechnung gegen von Hand nachgerechnete Fälle prüfen. Ein Vorzeichenfehler an
 * dieser Stelle heizt tagelang.
 *
 * Die relative Änderung ist der Kern des Projekts. Wohnzimmer 21, Küche 19, Bad 22
 * werden bei „+1 °C" zu 22, 20 und 23, nicht alle auf denselben Wert. Das kann die
 * Oberfläche der Anlage nicht.
 *
 * Grenzen und Schrittweite kommen vom Gerät. Was darüber hinausginge, wird auf die
 * Grenze gelegt und als begrenzt gekennzeichnet; was zwischen zwei Schritten liegt, wird auf
 * den nächsten gelegt und als gerundet gekennzeichnet. Beides steht in der Vorschau —
 * stillschweigend geschieht nichts davon.
 */
final readonly class TargetTemperatureCalculator
{
    /**
     * Eine Änderung um einen Betrag, bezogen auf den jeweiligen aktuellen Wert.
     */
    public function relative(float $current, float $delta, TemperatureRange $range): PlannedTarget
    {
        return $this->within($current + $delta, $range);
    }

    /**
     * Ein gemeinsamer Zielwert für alle. `null` heißt: Das Gerät nimmt ihn nicht an — und
     * gerundet wird ein ausdrücklich genannter Wert nicht.
     */
    public function absolute(float $value, TemperatureRange $range): ?PlannedTarget
    {
        return $range->accepts($value) ? new PlannedTarget($value) : null;
    }

    /**
     * Legt einen Wert in den Bereich und auf die Schrittweite des Geräts.
     */
    private function within(float $value, TemperatureRange $range): PlannedTarget
    {
        $limited = false;

        if ($value < $range->minimum) {
            $value = $range->minimum;
            $limited = true;
        }

        if ($value > $range->maximum) {
            $value = $range->maximum;
            $limited = true;
        }

        $snapped = $this->onStep($value, $range);

        // Als gerundet gilt erst, was sich um mehr als Gleitkommarauschen verschoben hat.
        return new PlannedTarget($snapped, $limited, abs($snapped - $value) > 0.001);
    }

    /**
     * Der nächstgelegene Wert auf der Schrittweite, gemessen ab dem kleinsten möglichen.
     */
    private function onStep(float $value, TemperatureRange $range): float
    {
        if ($range->step <= 0.0) {
            return $value;
        }

        $steps = round(($value - $range->minimum) / $range->step);

        return $range->minimum + $steps * $range->step;
    }
}
