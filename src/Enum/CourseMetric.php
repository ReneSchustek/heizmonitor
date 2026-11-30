<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was sich im Verlauf eines Raums zeichnen lässt.
 *
 * Nicht alles gehört auf dieselbe Achse. Temperaturen tun es — der Abstand zwischen
 * drinnen und draußen ist genau das, was man sehen will. Die Ventilstellung nicht: Sie
 * steht in Prozent, und auf einer Achse von 18 bis 23 Grad gezeichnet wäre sie eine Linie
 * ohne Bedeutung. Sie bekommt deshalb ihren eigenen Platz am unteren Rand.
 *
 * Jede Reihe ist auch ohne Farbe zu unterscheiden. Die Nummer wird in der Gestaltung
 * zu einem eigenen Strichmuster; wer Farben nicht trennt, liest die Muster.
 */
enum CourseMetric: string
{
    case Temperature = 'temperature';
    case Target = 'target';
    case Valve = 'valve';
    case Outside = 'outside';

    public function label(): string
    {
        return 'dashboard.metric.series.'.$this->value;
    }

    public function icon(): string
    {
        return match ($this) {
            self::Temperature => 'temperature-half',
            self::Target => 'gauge',
            self::Valve => 'droplet',
            self::Outside => 'cloud',
        };
    }

    /**
     * Ob die Größe auf der Temperaturachse liegt.
     *
     * Was hier `false` sagt, wird nicht mit einer Temperatur in dieselbe Skala gerechnet.
     */
    public function isTemperature(): bool
    {
        return self::Valve !== $this;
    }

    public function unit(): string
    {
        return self::Valve === $this ? 'measure.percent' : 'measure.celsius';
    }

    /**
     * Was gezeichnet wird, solange niemand etwas anderes gewählt hat.
     *
     * Ist und Soll: Die eine Linie ist die Wirkung, die andere die Vorgabe — erst zusammen
     * sagen sie etwas. Ventilstellung und Außentemperatur sind der zweite Blick.
     *
     * @return list<self>
     */
    public static function standard(): array
    {
        return [self::Temperature, self::Target];
    }

    /**
     * Die Größen zu ihren gespeicherten Werten — Unbekanntes fällt weg.
     *
     * Ohne gültige Auswahl gilt die Vorgabe. Eine leere Zeichnung wäre die Folge eines
     * Tippfehlers in der Adresszeile, und niemand wüsste, warum.
     *
     * @param list<string> $values
     *
     * @return list<self>
     */
    public static function fromValues(array $values): array
    {
        $metrics = array_values(array_filter(array_map(self::tryFrom(...), $values)));

        return [] === $metrics ? self::standard() : $metrics;
    }
}
