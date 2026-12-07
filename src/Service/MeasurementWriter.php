<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Measurement;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Enum\OperatingMode;
use App\Port\Dto\DeviceReading;
use App\Repository\MeasurementRepository;

/**
 * Schreibt, was ein Gerät gemeldet hat — und nur das.
 *
 * Fehlt ein Wert, entsteht keine Zeile. Kein Nullwert, keine Wiederholung des letzten
 * Werts, kein Platzhalter. Eine fortgeschriebene Null sähe in jeder Auswertung aus wie eine
 * Messung und wäre eine Behauptung, die niemand aufgestellt hat.
 *
 * Derselbe Punkt zweimal ist derselbe Punkt. Gerät, Metrik und Messzeitpunkt bilden
 * den Schlüssel; eine doppelt zugestellte Nachricht erzeugt deshalb keinen zweiten Wert.
 */
final readonly class MeasurementWriter
{
    public function __construct(
        private MeasurementRepository $measurements,
    ) {
    }

    /**
     * @param list<array{device: SmartHomeDevice, reading: DeviceReading}> $batch
     *
     * @return int wie viele Werte geschrieben wurden
     */
    public function write(array $batch): int
    {
        $measurements = [];

        foreach ($batch as $entry) {
            $measurements = [...$measurements, ...$this->measurementsOf($entry['device'], $entry['reading'])];
        }

        // Ein `flush()` je Durchlauf und nicht je Wert: Der Unterschied ist eine
        // Datenbankrunde je Messwert, bei jeder Abfrage der Anlage.
        $this->measurements->saveAll($measurements);

        return \count($measurements);
    }

    /**
     * @return list<Measurement>
     */
    private function measurementsOf(SmartHomeDevice $device, DeviceReading $reading): array
    {
        $moment = Measurement::toWholeSeconds($reading->measuredAt);
        $existing = $this->measurements->metricsAt($device, $moment);
        $measurements = [];

        foreach ($reading->values as $name => $value) {
            $metric = self::metricOf($name);
            $number = null === $metric ? null : self::numberOf($metric, $value);

            if (null === $metric || null === $number || \in_array($metric->value, $existing, true)) {
                continue;
            }

            $measurements[] = new Measurement($device, $moment, $metric, $number);
            $changed = $this->changeOf($device, $reading, $name, $metric, $number);

            if (null !== $changed) {
                $measurements[] = $changed;
            }
        }

        return $measurements;
    }

    /**
     * Der Wert noch einmal zum Zeitpunkt seines Wechsels, wo das Gerät ihn meldet.
     *
     * Ein Fenster, das zwei Minuten nach der Abfrage aufging, stünde sonst erst bei der nächsten
     * Abfrage offen. Der Wechsel kommt bei jeder Abfrage erneut und wird nur einmal abgelegt.
     */
    private function changeOf(SmartHomeDevice $device, DeviceReading $reading, string $name, MeasurementMetric $metric, float $number): ?Measurement
    {
        $at = $reading->changedAt[$name] ?? null;

        if (null === $at) {
            return null;
        }

        $at = Measurement::toWholeSeconds($at);

        if ($at >= Measurement::toWholeSeconds($reading->measuredAt) || \in_array($metric->value, $this->measurements->metricsAt($device, $at), true)) {
            return null;
        }

        return new Measurement($device, $at, $metric, $number);
    }

    private static function metricOf(string $name): ?MeasurementMetric
    {
        $capability = Capability::tryFrom($name);

        return null === $capability ? null : MeasurementMetric::fromCapability($capability);
    }

    /**
     * Der Zahlenwert zu einer Meldung. `null` heißt: Damit lässt sich keine Zeitreihe
     * führen — dann entsteht auch kein Wert, statt einen zu erfinden.
     */
    private static function numberOf(MeasurementMetric $metric, float|int|bool|string $value): ?float
    {
        if (\is_bool($value)) {
            return \in_array($metric, [MeasurementMetric::Window, MeasurementMetric::Preheat, MeasurementMetric::Heating], true) ? (float) $value : null;
        }

        if (\is_string($value)) {
            return MeasurementMetric::Mode === $metric
                ? OperatingMode::tryFrom($value)?->code()
                : null;
        }

        return (float) $value;
    }
}
