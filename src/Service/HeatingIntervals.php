<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingInterval;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Repository\HeatingIntervalRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\DatabaseMoment;
use App\ValueObject\DetectedInterval;
use App\ValueObject\DetectionOptions;
use App\ValueObject\Duration;
use App\ValueObject\MeasurementPoint;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Schreibt Heizintervalle aus der Messreihe fort.
 *
 * Das Verfahren selbst steht woanders. `HeatingDetector` kennt weder Datenbank noch
 * Uhr; hier wird geladen, zugeordnet und gespeichert. Die Trennung ist der Grund, warum
 * sich die Erkennung gegen von Hand aufgeschriebene Reihen prüfen lässt.
 *
 * Neuberechnen ist verlustfrei wiederholbar. Der betroffene Zeitraum wird geräumt und
 * neu gerechnet; derselbe Zeitraum ergibt dieselben Intervalle. Ohne diese Zusage wäre
 * jede Korrektur am Verfahren ein Risiko.
 *
 * Gerechnet wird über die Fenstergrenze hinaus. Wer nur bis zum Ende des Fensters
 * rechnete, ließe jedes Intervall dort enden — und zwar mitten im Heizen. Geschrieben wird
 * trotzdem nur, was im Fenster beginnt.
 */
final readonly class HeatingIntervals
{
    /**
     * So weit zurück wird nach der laufenden Abfrage neu gerechnet.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const string RECENT = '-1 day';

    public function __construct(
        private Connection $database,
        private HeatingIntervalRepository $intervals,
        private SmartHomeDeviceRepository $devices,
        private HeatingDetector $detector,
        private DeviceRooms $rooms,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Rechnet den zurückliegenden Tag eines Geräts neu — der Weg nach jeder Abfrage.
     *
     * @return int wie viele Intervalle im Fenster stehen
     */
    public function refresh(SmartHomeDevice $device): int
    {
        return $this->rebuild($device, $this->clock->now()->modify(self::RECENT));
    }

    /**
     * @return int wie viele Intervalle im Fenster stehen
     */
    public function rebuild(SmartHomeDevice $device, \DateTimeImmutable $from, ?\DateTimeImmutable $until = null): int
    {
        $until ??= $this->clock->now();

        $oldest = $this->oldestPointOf($device);

        // Ohne Rohdaten gibt es nichts neu zu rechnen; die Intervalle überleben die Frist.
        if (null === $oldest) {
            return 0;
        }

        // Ein Intervall, das vor dem Fenster begann und hineinreicht, gehört ganz dazu —
        // sonst schnitte die Neuberechnung es mitten entzwei.
        $from = $this->intervals->findOverlapping($device, $from)?->getStartedAt() ?? $from;
        $from = max($from, $oldest);

        $this->intervals->removeAll($this->intervals->findBetween($device, $from, $until));

        $detected = $this->detector->detect($this->pointsOf($device, $from), $this->options());
        $written = [];

        foreach ($detected as $interval) {
            if ($interval->startedAt < $from || $interval->startedAt >= $until) {
                continue;
            }

            $written[] = $this->entityFrom($device, $interval);
        }

        $this->intervals->saveAll($written);

        return \count($written);
    }

    /**
     * Rechnet alle Geräte eines Objekts neu.
     *
     * @return int wie viele Intervalle entstanden sind
     */
    public function rebuildProperty(Property $property, \DateTimeImmutable $from, ?\DateTimeImmutable $until = null): int
    {
        $written = 0;

        foreach ($this->devices->findForProperty($property) as $device) {
            $written += $this->rebuild($device, $from, $until);
        }

        return $written;
    }

    private function entityFrom(SmartHomeDevice $device, DetectedInterval $interval): HeatingInterval
    {
        return new HeatingInterval(
            $device,
            // Der Raum von damals, nicht der von heute: Ein Gerät kann inzwischen umgezogen
            // sein, und die Auswertung des letzten Winters soll trotzdem stimmen.
            $this->rooms->roomAt($device, $interval->startedAt),
            $interval,
            HeatingDetector::VERSION,
        );
    }

    /**
     * Die Schwellen aus den Einstellungen. Sie stehen nicht im Verfahren: Ein Stellantrieb,
     * der schon bei fünf Prozent Wärme durchlässt, und einer, der erst bei zwanzig anfängt,
     * sind beide üblich.
     */
    private function options(): DetectionOptions
    {
        return new DetectionOptions(
            (float) $this->settings->getInt('heating.valve_threshold'),
            $this->settings->getDecimal('heating.hysteresis'),
            Duration::seconds($this->settings->getDuration('heating.minimum_duration')),
            Duration::seconds($this->settings->getDuration('heating.gap_limit')),
        );
    }

    private function oldestPointOf(SmartHomeDevice $device): ?\DateTimeImmutable
    {
        return DatabaseMoment::orNull($this->database->fetchOne(
            'SELECT MIN(measured_at) FROM app_measurement WHERE device_id = :device',
            ['device' => (int) $device->getId()],
        ));
    }

    /**
     * Die Messpunkte eines Geräts ab einem Zeitpunkt — je Zeitpunkt alle Metriken beisammen.
     *
     * @return list<MeasurementPoint>
     */
    private function pointsOf(SmartHomeDevice $device, \DateTimeImmutable $from): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT m.measured_at, m.metric, m.value
             FROM app_measurement m
             WHERE m.device_id = :device AND m.measured_at >= CAST(:from AS timestamptz)
             ORDER BY m.measured_at ASC, m.metric ASC',
            ['device' => (int) $device->getId(), 'from' => $from->format('Y-m-d H:i:sP')],
        );

        /** @var array<string, array<string, float>> $byMoment */
        $byMoment = [];

        foreach ($rows as $row) {
            $byMoment[(string) $row['measured_at']][(string) $row['metric']] = (float) $row['value'];
        }

        $points = [];

        foreach ($byMoment as $moment => $values) {
            $at = DatabaseMoment::orNull($moment);

            if (null !== $at) {
                $points[] = new MeasurementPoint($at, $values);
            }
        }

        return $points;
    }
}
