<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeDevice;
use App\Entity\TemporaryOverride;
use App\Enum\ControlCommandState;
use App\Enum\ControlOperation;
use App\Repository\ControlCommandRepository;
use App\ValueObject\ConfirmedChange;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Hält den Wert einer laufenden Auszeit an den Geräten.
 *
 * Die Anlage hat einen eigenen Zeitplan. Er setzt einen von außen gesetzten Sollwert
 * am nächsten Schaltpunkt zurück — eine Absenkung um sieben Uhr ist um sieben Uhr fünf
 * wieder weg. Deshalb wird in festem Abstand nachgelesen und, wo der Wert abweicht,
 * erneut gesendet.
 *
 * Gesendet wird der Wert, der beim Beginn bestätigt wurde. Auch bei einer relativen
 * Auszeit: „Zwei Grad kälter" auf den zurückgesetzten Wert gerechnet ergäbe etwas anderes,
 * als jemand bestätigt hat.
 *
 * Ein Gerät mit wartendem Befehl bleibt unberührt. Ein zweiter Befehl daneben überholte
 * den ersten, und welcher zuletzt ankommt, wäre Zufall.
 */
#[WithMonologChannel('control')]
final readonly class OverrideHold
{
    /** Was beim Vergleich von gewolltem und gemeldetem Wert noch als gleich gilt. */
    private const float TOLERANCE = 0.05;

    public function __construct(
        private CurrentTargets $targets,
        private ControlCommandRepository $commands,
        private HeatingControlService $control,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Liest nach und setzt nach.
     *
     * @return int wie viele Geräte nachgesetzt wurden
     */
    public function hold(TemporaryOverride $override, \DateTimeImmutable $now): int
    {
        $override->checked($now);
        $changes = $this->drifted($override);

        if ([] === $changes) {
            return 0;
        }

        $this->control->apply($changes, ControlOperation::SetTarget, \sprintf('Nachgesetzt: %s', $override->getName()), $override->getActor());

        $this->logger->info('Auszeit {override}: {count} Geräte nachgesetzt, ihr Sollwert war zurückgesetzt.', [
            'override' => $override->getName(),
            'count' => \count($changes),
            'devices' => array_map(static fn (ConfirmedChange $change): string => $change->device->getName(), $changes),
        ]);

        return \count($changes);
    }

    /**
     * Die Geräte, an denen nicht mehr steht, was die Auszeit gesetzt hat.
     *
     * Ein Gerät, das gerade nichts meldet, fehlt hier: Ohne gelesenen Wert gibt es keine
     * Abweichung, nur eine Lücke.
     *
     * @return list<ConfirmedChange>
     */
    private function drifted(TemporaryOverride $override): array
    {
        $wanted = $this->wantedOf($override);
        $current = $this->targets->of(array_map(static fn (array $entry): SmartHomeDevice => $entry[0], $wanted));
        $changes = [];

        foreach ($wanted as [$device, $celsius]) {
            $reported = $current[(int) $device->getId()] ?? null;

            if (null !== $reported && abs($reported - $celsius) > self::TOLERANCE) {
                $changes[] = new ConfirmedChange($device, $celsius);
            }
        }

        return $changes;
    }

    /**
     * Was die Auszeit an welchem Gerät gesetzt hat — nur, wo es gelang.
     *
     * @return list<array{0: SmartHomeDevice, 1: float}>
     */
    private function wantedOf(TemporaryOverride $override): array
    {
        $applied = $override->getAppliedBy();

        if (null === $applied) {
            return [];
        }

        $wanted = [];

        foreach ($applied->getCommands() as $command) {
            $celsius = $command->getParameters()['celsius'] ?? null;

            if (ControlCommandState::Success !== $command->getState() || !is_numeric($celsius)) {
                continue;
            }

            if ($this->commands->hasOpenFor($command->getDevice())) {
                continue;
            }

            $wanted[] = [$command->getDevice(), (float) $celsius];
        }

        return $wanted;
    }
}
