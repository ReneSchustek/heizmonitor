<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ControlCommandGroup;
use App\Message\PollConnection;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Schließt eine Steueraktion ab, sobald alle ihre Befehle durch sind.
 *
 * „Vier von fünf" ist ein eigener Zustand. Wer einen Teilfehler als Fehlschlag ausgibt,
 * lässt vier erledigte Räume unter den Tisch fallen; wer ihn als Erfolg ausgibt,
 * verschweigt den fünften.
 *
 * Nach dem Abschluss wird eine Abfrage angestoßen. Die Kacheln der Startseite zeigen
 * Gemessenes, nicht Gesetztes — ohne frische Abfrage stünde dort nach einer Aktion noch
 * minutenlang der alte Sollwert. Den neuen dort einzusetzen, ohne ihn gemessen zu haben,
 * wäre eine erfundene Zahl; ihn zu messen, ist der ehrliche Weg. Angestoßen wird der
 * gewöhnliche Abfragelauf, kein zweiter.
 */
final readonly class ControlGroups
{
    public function __construct(
        private ControlCommandGroupRepository $groups,
        private ControlCommandRepository $commands,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function close(ControlCommandGroup $group): void
    {
        if ($group->getState()->isFinished()) {
            return;
        }

        $outcome = $this->commands->outcomeOf($group);

        if ($outcome['open'] > 0) {
            // Es laufen noch Befehle. Die Gruppe schließt der letzte von ihnen.
            return;
        }

        $group->finish($outcome['successful'], $outcome['failed'], $this->clock->now());
        $this->groups->save($group);

        $this->requestReading($group);
    }

    /**
     * Bittet die beteiligten Anlagen um frische Werte — je Verbindung eine Nachricht.
     *
     * Asynchron und nicht hier: Eine Anlage, die nicht antwortet, darf den Abschluss einer
     * Aktion nicht aufhalten. Bis die Abfrage gelaufen ist, steht in den Kacheln der zuletzt
     * gemessene Wert — alt, aber nicht erfunden.
     */
    private function requestReading(ControlCommandGroup $group): void
    {
        $connections = [];

        foreach ($group->getCommands() as $command) {
            $connections[(int) $command->getDevice()->getConnection()->getId()] = true;
        }

        foreach (array_keys($connections) as $connection) {
            $this->bus->dispatch(new PollConnection($connection));
        }
    }
}
