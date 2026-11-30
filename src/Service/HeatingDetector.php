<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\DetectionStage;
use App\Enum\MeasurementMetric;
use App\ValueObject\DetectedInterval;
use App\ValueObject\DetectionOptions;
use App\ValueObject\IntervalDraft;
use App\ValueObject\MeasurementPoint;

/**
 * Macht aus einzelnen Messpunkten Heizintervalle.
 *
 * Der Detektor kennt weder Datenbank noch Uhr. Er bekommt eine Folge von Messpunkten
 * und gibt Intervalle zurück. Nur so lässt sich das Verfahren gegen von Hand aufgeschriebene
 * Reihen prüfen — und darauf kommt es an: Ein systematischer Fehler hier verfälscht jede
 * spätere Auswertung, ohne aufzufallen.
 *
 * Das Verfahren arbeitet gestuft, weil nicht jedes Gerät dasselbe meldet:
 *
 * 1. Gemeldeter Heizzustand. Das Gerät sagt selbst, ob es Wärme anfordert. Stärkster
 *    Beleg; ein Intervall beginnt mit dem Wechsel auf „heizt" und endet mit dem Wechsel
 *    zurück.
 * 2. Ventilstellung. Überschreitet die Öffnung die eingestellte Schwelle, läuft ein
 *    Intervall; unterschreitet sie sie, endet es.
 * 3. Ist und Soll. Liegt die gemessene Temperatur um mehr als die Hysterese unter dem
 *    Sollwert oder heizt der Regler vor einem Schaltpunkt vor, wird geheizt. Schwächster
 *    Beleg — eine begründete Annahme, und als solche gekennzeichnet.
 *
 * Die Stufe wird einmal für die ganze Reihe bestimmt und nicht je Punkt: Ein Gerät, das
 * innerhalb eines Tages zwischen zwei Stufen hin und her wechselte, ergäbe Intervalle, die
 * sich nicht mehr miteinander vergleichen lassen.
 *
 * Kurze Ausschläge sind keine Intervalle. Was die Mindestdauer nicht erreicht, wird
 * verworfen.
 *
 * Eine Datenlücke beendet ein Intervall. Ein durchgehendes Intervall über eine
 * achtstündige Lücke wäre eine Behauptung über eine Zeit, für die keine Werte vorliegen.
 * Ein so beendetes Intervall trägt den Vermerk.
 */
final readonly class HeatingDetector
{
    /**
     * Die Fassung des Verfahrens. Sie steht an jedem Intervall: Ändert sich eine Regel,
     * sind alte Intervalle als nach altem Verfahren erkannt erkennbar.
     */
    public const string VERSION = 'v3';

    /**
     * @param list<MeasurementPoint> $points nach Zeitpunkt aufsteigend
     *
     * @return list<DetectedInterval>
     */
    public function detect(array $points, DetectionOptions $options): array
    {
        $stage = self::stageOf($points);

        if (null === $stage) {
            // Das Gerät meldet nichts, woraus sich ein Heizen ableiten ließe. Dann gibt es
            // keine Intervalle — und keine geratenen.
            return [];
        }

        $intervals = [];
        $draft = null;
        $previous = null;

        foreach ($points as $point) {
            if (null !== $previous && $point->secondsSince($previous) > $options->gapSeconds) {
                $this->collect($intervals, $draft?->finished($previous->moment, true), $options);
                $draft = null;
                // Nach der Lücke beginnt die Beobachtung neu: Der Punkt davor sagt nichts
                // mehr über den danach.
                $previous = null;
            }

            $heating = self::isHeating($stage, $point, $options);

            if ($heating && null === $draft) {
                $draft = new IntervalDraft($point->moment, $stage);
            } elseif (!$heating && null !== $draft) {
                $this->collect($intervals, $draft->finished($point->moment, false), $options);
                $draft = null;
            }

            $draft?->add($point);
            $previous = $point;
        }

        // Was am Ende der Reihe noch läuft, bleibt offen. Ein Ende „bis jetzt" wäre eine
        // Aussage über eine Zeit, die noch nicht vorbei ist.
        if (null !== $draft) {
            $intervals[] = $draft->running();
        }

        return $intervals;
    }

    /**
     * @param list<DetectedInterval> $intervals
     */
    private function collect(array &$intervals, ?DetectedInterval $interval, DetectionOptions $options): void
    {
        if (null === $interval) {
            return;
        }

        // Was die Mindestdauer nicht erreicht, ist ein Ausschlag und kein Heizvorgang.
        if (($interval->seconds() ?? 0) < $options->minimumSeconds) {
            return;
        }

        $intervals[] = $interval;
    }

    /**
     * Welche Stufe die Reihe trägt — die stärkste, für die Werte vorliegen.
     *
     * @param list<MeasurementPoint> $points
     */
    private static function stageOf(array $points): ?DetectionStage
    {
        $seen = [];

        foreach ($points as $point) {
            foreach ([MeasurementMetric::Heating, MeasurementMetric::Valve, MeasurementMetric::Temperature, MeasurementMetric::Target] as $metric) {
                if ($point->has($metric)) {
                    $seen[$metric->value] = true;
                }
            }
        }

        return match (true) {
            isset($seen[MeasurementMetric::Heating->value]) => DetectionStage::Reported,
            isset($seen[MeasurementMetric::Valve->value]) => DetectionStage::Valve,
            isset($seen[MeasurementMetric::Temperature->value], $seen[MeasurementMetric::Target->value]) => DetectionStage::Comparison,
            default => null,
        };
    }

    /**
     * Ob zu diesem Zeitpunkt geheizt wurde.
     */
    private static function isHeating(
        DetectionStage $stage,
        MeasurementPoint $point,
        DetectionOptions $options,
    ): bool {
        return match ($stage) {
            // Der Heizzustand ist 1 oder 0; 0,5 trennt beide.
            DetectionStage::Reported => 0.5 < ($point->value(MeasurementMetric::Heating) ?? 0.0),
            DetectionStage::Valve => $options->valveThreshold < ($point->value(MeasurementMetric::Valve) ?? 0.0),
            // Beim Vorheizen meldet der Regler bis zum Schaltpunkt den alten Sollwert.
            DetectionStage::Comparison => self::isBelowTarget($point, $options) || 0.5 < ($point->value(MeasurementMetric::Preheat) ?? 0.0),
        };
    }

    /**
     * Die dritte Stufe: Ist liegt spürbar unter Soll.
     *
     * Ein Steigen wird nicht verlangt. Die Reihe kommt von einem Gerät, das Ist und Soll
     * zugleich meldet, also selbst misst und regelt: Liegt es unter seinem Sollwert, öffnet es.
     * Und Regler messen in halben Grad; beim Aufheizen bleibt der Wert über mehrere Abfragen
     * gleich, ein Steigen von Punkt zu Punkt zerlegte jedes Heizen in Ausschläge.
     */
    private static function isBelowTarget(MeasurementPoint $point, DetectionOptions $options): bool
    {
        $temperature = $point->value(MeasurementMetric::Temperature);
        $target = $point->value(MeasurementMetric::Target);

        if (null === $temperature || null === $target) {
            return false;
        }

        return $temperature < $target - $options->hysteresis;
    }
}
