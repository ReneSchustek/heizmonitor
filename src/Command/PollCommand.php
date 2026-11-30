<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\SmartHomeConnection;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ConnectionPoller;
use App\Service\DryRun;
use App\ValueObject\PollResult;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fragt die Anlagen von Hand ab.
 *
 * Gedacht für den ersten Lauf und für die Fehlersuche: Der Zeitplan macht dasselbe, nur
 * ohne jemanden, der zusieht.
 */
#[AsCommand(name: 'app:poll', description: 'Fragt fällige Verbindungen ab und schreibt die Messwerte.')]
final class PollCommand
{
    public function __construct(
        private readonly DryRun $dryRun,
        private readonly SmartHomeConnectionRepository $connections,
        private readonly ConnectionPoller $poller,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Kennung einer einzelnen Verbindung; ohne Angabe alle fälligen')]
        ?int $connection = null,
        #[Option(description: 'Auch Verbindungen abfragen, die noch nicht fällig sind')]
        bool $force = false,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!$dryRun) {
            return $this->perform($io, $connection, $force);
        }

        $io->note($this->translator->trans('console.poll.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io, $connection, $force));
    }

    private function perform(
        SymfonyStyle $io,
        #[Option(description: 'Kennung einer einzelnen Verbindung; ohne Angabe alle fälligen')]
        ?int $connection = null,
        #[Option(description: 'Auch Verbindungen abfragen, die noch nicht fällig sind')]
        bool $force = false,
    ): int {
        $chosen = $this->chosen($connection, $force);

        if ([] === $chosen) {
            $io->warning($this->translator->trans('console.poll.none_due'));

            return Command::SUCCESS;
        }

        $results = array_map(fn (SmartHomeConnection $each): PollResult => $this->poller->poll($each), $chosen);

        return $this->report($io, $results);
    }

    /**
     * @param list<PollResult> $results
     */
    private function report(SymfonyStyle $io, array $results): int
    {
        $failed = 0;

        foreach ($results as $result) {
            if (!$result->successful) {
                ++$failed;
                $io->warning($this->translator->trans('console.poll.failed_one', [
                    '%connection%' => $result->connection->getName(),
                    '%reason%' => (string) $result->problem,
                ]));

                continue;
            }

            $io->text($this->translator->trans('console.poll.line', [
                '%connection%' => $result->connection->getName(),
                '%written%' => $result->written,
                '%devices%' => $result->devices,
            ]).(null === $result->problem
                ? ''
                : ' '.$this->translator->trans('console.poll.skipped', ['%reason%' => $result->problem])));
        }

        // Teilfehler bleibt Teilfehler: Die Zahl steht dabei, nicht nur ein Wort.
        if ($failed > 0) {
            $io->error($this->translator->trans('console.poll.failed', [
                '%failed%' => $failed,
                '%total%' => \count($results),
            ]));

            return Command::FAILURE;
        }

        $io->success($this->translator->trans('console.poll.done', ['%count%' => \count($results)]));

        return Command::SUCCESS;
    }

    /**
     * @return list<SmartHomeConnection>
     */
    private function chosen(?int $id, bool $force): array
    {
        if (null !== $id) {
            $connection = $this->connections->find($id);

            return null === $connection ? [] : [$connection];
        }

        if ($force) {
            return array_values(array_filter(
                $this->connections->findAll(),
                static fn (SmartHomeConnection $connection): bool => $connection->shouldBePolled(),
            ));
        }

        return $this->connections->findDue($this->clock->now());
    }
}
