<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;

/**
 * Alle anwendbaren Hochrechnungen einer Periode — und die Verfahren, die nicht gehen.
 *
 * Die Spannweite ist die Auskunft, nicht der Einzelwert. Wenn linear 1.140 und
 * wetterbereinigt 980 Einheiten ergibt, ist der Unterschied die eigentliche Information.
 * Eine einzelne Prognosezahl täuschte eine Genauigkeit vor, die es nicht gibt — deshalb
 * zeigt die Oberfläche zuerst „voraussichtlich 980 bis 1.140".
 *
 * Ein Verfahren ohne Voraussetzungen liefert keinen Ersatzwert. Es steht mit seinem
 * Grund daneben; eine Zahl „damit die Spalte gefüllt ist" wäre erfunden.
 */
final readonly class ForecastRange
{
    /**
     * @param list<Forecast>       $forecasts die anwendbaren Verfahren
     * @param array<string, string> $refusals Verfahrensschlüssel auf Übersetzungsschlüssel
     *                                        des Grundes
     */
    public function __construct(
        public ?Room $room,
        public array $forecasts,
        public array $refusals = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->forecasts;
    }

    public function lowest(): ?Forecast
    {
        return $this->extreme(true);
    }

    public function highest(): ?Forecast
    {
        return $this->extreme(false);
    }

    /**
     * Ob sich die Verfahren nennenswert unterscheiden — dann ist die Spannweite die
     * Aussage und kein Einzelwert.
     */
    public function spans(): bool
    {
        $lowest = $this->lowest();
        $highest = $this->highest();

        return null !== $lowest && null !== $highest && 0 !== $lowest->value->compareTo($highest->value);
    }

    private function extreme(bool $lowest): ?Forecast
    {
        $found = null;

        foreach ($this->forecasts as $forecast) {
            if (null === $found) {
                $found = $forecast;

                continue;
            }

            $comparison = $forecast->value->compareTo($found->value);

            if ($lowest ? $comparison < 0 : $comparison > 0) {
                $found = $forecast;
            }
        }

        return $found;
    }
}
