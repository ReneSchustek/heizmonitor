<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Anomaly;
use App\Entity\Property;
use App\Enum\AnomalyKind;
use App\Repository\AnomalyRepository;
use App\Service\Anomaly\AnomalyDetector;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Der Prüflauf: aus Beobachtungen werden fortgeschriebene Auffälligkeiten.
 *
 * Eine fortdauernde Auffälligkeit ist ein Datensatz. Ein Eintrag je Lauf ergäbe bei einem
 * seit drei Tagen nicht erreichbaren Gerät über achthundert Zeilen, und niemand liest die
 * achthundertste.
 *
 * Was nicht mehr beobachtet wird, endet. Es verschwindet nicht: Was einmal auffiel,
 * bleibt nachlesbar. Ein Hinweis, der sich von selbst aus der Liste nimmt, war hinterher nie
 * da.
 *
 * Eine verworfene kehrt für eine Weile nicht zurück. Wer einen Hinweis als „für diesen
 * Fall keiner" abgetan hat, bekommt ihn nicht am nächsten Tag erneut — sonst ist die
 * Schaltfläche eine ohne Wirkung.
 *
 * Der Lauf ändert nichts außer den Auffälligkeiten selbst.
 */
final readonly class AnomalyScan
{
    /** Wie lange eine verworfene Auffälligkeit derselben Art schweigt, in Tagen. */
    private const string DISMISS_DAYS = 'anomaly.dismiss_days';

    /**
     * @param iterable<AnomalyDetector> $detectors
     */
    public function __construct(
        #[AutowireIterator('app.anomaly_detector')]
        private iterable $detectors,
        private AnomalyInputFactory $inputs,
        private AnomalyRepository $anomalies,
        private SettingService $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Prüft ein Objekt und schreibt das Ergebnis fort.
     *
     * @param bool $liveOnly nur die Arten, die im häufigen Takt geprüft werden
     *
     * @return int wie viele Auffälligkeiten neu entstanden sind
     */
    public function run(Property $property, bool $liveOnly = false): int
    {
        $input = $this->inputs->for($property, $liveOnly);
        $moment = $this->clock->now();
        $observed = [];
        $created = 0;

        foreach ($this->detectors as $detector) {
            if ($liveOnly && !$detector->kind()->isLive()) {
                continue;
            }

            foreach ($detector->detect($input) as $observation) {
                $observed[$this->keyOf($observation)] = true;
                $created += $this->record($input, $observation, $moment) ? 1 : 0;
            }
        }

        $this->endVanished($property, $observed, $moment, $liveOnly);

        return $created;
    }

    /**
     * Legt an oder schreibt fort.
     *
     * @return bool ob eine neue Auffälligkeit entstanden ist
     */
    private function record(AnomalyInput $input, AnomalyObservation $observation, \DateTimeImmutable $moment): bool
    {
        $property = $input->property;
        $running = $this->anomalies->findRunning($observation->kind, $property, $observation->room, $observation->device);

        if (null !== $running) {
            $running->continue($moment, $observation->values, $observation->coverage, $observation->variant);
            $this->anomalies->save($running);

            return false;
        }

        if ($this->isSilenced($property, $observation, $moment)) {
            return false;
        }

        $anomaly = new Anomaly(
            $property,
            $observation->kind,
            $input->policy->severityFor($observation->kind, $observation->room, $observation->device),
            $observation->startedAt,
            $observation->values,
            $observation->coverage,
        );
        $anomaly->setRoom($observation->room);
        $anomaly->setDevice($observation->device);
        $anomaly->continue($moment, $observation->values, $observation->coverage, $observation->variant);
        $this->anomalies->save($anomaly);

        return true;
    }

    /**
     * Ob diese Art an diesem Gegenstand noch in der Sperrfrist einer verworfenen liegt.
     */
    private function isSilenced(Property $property, AnomalyObservation $observation, \DateTimeImmutable $moment): bool
    {
        $dismissed = $this->anomalies->findLastDismissed(
            $observation->kind,
            $property,
            $observation->room,
            $observation->device,
        );

        $handled = $dismissed?->getHandledAt();

        if (!$handled instanceof \DateTimeImmutable) {
            return false;
        }

        $days = max($this->settings->getInt(self::DISMISS_DAYS), 0);

        return $handled->modify(\sprintf('+%d days', $days)) > $moment;
    }

    /**
     * Beendet, was in diesem Lauf nicht mehr beobachtet wurde.
     *
     * Nur die Arten, die dieser Lauf überhaupt geprüft hat. Beendete der häufige Lauf eine
     * Verbrauchsauffälligkeit, weil er sie nicht geprüft hat, löschte er eine Beobachtung
     * mit einem Nichtwissen.
     *
     * @param array<string, bool> $observed
     */
    private function endVanished(Property $property, array $observed, \DateTimeImmutable $moment, bool $liveOnly): void
    {
        $ended = [];

        foreach ($this->anomalies->findFiltered($property, null, null, null, null) as $anomaly) {
            if (!$anomaly->stillRuns() || !$this->wasChecked($anomaly->getKind(), $liveOnly)) {
                continue;
            }

            if (!isset($observed[$this->keyOfAnomaly($anomaly)])) {
                $anomaly->end($moment);
                $ended[] = $anomaly;
            }
        }

        $this->anomalies->saveAll($ended);
    }

    private function wasChecked(AnomalyKind $kind, bool $liveOnly): bool
    {
        return !$liveOnly || $kind->isLive();
    }

    private function keyOf(AnomalyObservation $observation): string
    {
        return \sprintf(
            '%s|%d|%d',
            $observation->kind->value,
            (int) $observation->room?->getId(),
            (int) $observation->device?->getId(),
        );
    }

    private function keyOfAnomaly(Anomaly $anomaly): string
    {
        return \sprintf(
            '%s|%d|%d',
            $anomaly->getKind()->value,
            (int) $anomaly->getRoom()?->getId(),
            (int) $anomaly->getDevice()?->getId(),
        );
    }
}
