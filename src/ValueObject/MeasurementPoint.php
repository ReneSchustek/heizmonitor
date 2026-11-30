<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\MeasurementMetric;

/**
 * Was ein Gerät zu einem Zeitpunkt gemeldet hat — alle Metriken beisammen.
 *
 * Die Messreihe führt je Metrik eine Zeile; die Erkennung braucht dagegen den ganzen
 * Augenblick: Ob geheizt wurde, entscheidet sich aus Ventil, Ist und Soll desselben
 * Zeitpunkts.
 *
 * Was fehlt, fehlt. Ein Gerät ohne Ventilrückmeldung hat hier keinen Ventilwert — und
 * keine Null, die ein geschlossenes Ventil behauptete.
 */
final readonly class MeasurementPoint
{
    /**
     * @param array<string, float> $values je Metrik ein Wert
     */
    public function __construct(
        public \DateTimeImmutable $moment,
        public array $values = [],
    ) {
    }

    public function has(MeasurementMetric $metric): bool
    {
        return \array_key_exists($metric->value, $this->values);
    }

    public function value(MeasurementMetric $metric): ?float
    {
        return $this->values[$metric->value] ?? null;
    }

    /**
     * Die Sekunden zwischen diesem und einem früheren Punkt.
     */
    public function secondsSince(self $earlier): int
    {
        return $this->moment->getTimestamp() - $earlier->moment->getTimestamp();
    }
}
