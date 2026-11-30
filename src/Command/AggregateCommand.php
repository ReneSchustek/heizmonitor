<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Property;
use App\Repository\PropertyRepository;
use App\Service\Aggregation;
use App\Service\DryRun;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Verdichtet einen Zeitraum nach.
 *
 * Der nächtliche Lauf macht dasselbe für den Vortag. Dieser Befehl ist der Weg, einen
 * vergessenen oder falsch gerechneten Zeitraum neu zu rechnen — solange die Rohdaten noch
 * da sind.
 */
#[AsCommand(name: 'app:aggregate', description: 'Verdichtet Messwerte zu Tages- und Monatskennzahlen.')]
final class AggregateCommand
{
    public function __construct(
        private readonly DryRun $dryRun,
        private readonly PropertyRepository $properties,
        private readonly Aggregation $aggregation,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Erster Tag, als JJJJ-MM-TT; ohne Angabe der Vortag')]
        ?string $from = null,
        #[Option(description: 'Letzter Tag, als JJJJ-MM-TT; ohne Angabe wie --from')]
        ?string $to = null,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!$dryRun) {
            return $this->perform($io, $from, $to);
        }

        $io->note($this->translator->trans('console.aggregate.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io, $from, $to));
    }

    private function perform(
        SymfonyStyle $io,
        #[Option(description: 'Erster Tag, als JJJJ-MM-TT; ohne Angabe der Vortag')]
        ?string $from = null,
        #[Option(description: 'Letzter Tag, als JJJJ-MM-TT; ohne Angabe wie --from')]
        ?string $to = null,
    ): int {
        $first = $this->day($from) ?? $this->clock->now()->modify('-1 day');
        $last = $this->day($to) ?? $first;

        if ($last < $first) {
            $io->error($this->translator->trans('console.aggregate.bad_range'));

            return Command::INVALID;
        }

        $properties = $this->properties->findBy(['active' => true]);

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.aggregate.no_property'));

            return Command::SUCCESS;
        }

        foreach ($properties as $property) {
            $this->aggregateProperty($io, $property, $first, $last);
        }

        return Command::SUCCESS;
    }

    private function aggregateProperty(SymfonyStyle $io, Property $property, \DateTimeImmutable $first, \DateTimeImmutable $last): void
    {
        $io->section($property->getName());
        $days = 0;
        $written = 0;
        $months = [];

        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $written += $this->aggregation->daily($property, $day);
            $months[$day->format('Y-m-01')] = $day;
            ++$days;
        }

        // Die Monate zuletzt und aus den Tageswerten: Zwei Wege zur selben Zahl driften
        // auseinander, sobald einer geändert wird.
        foreach ($months as $month) {
            $written += $this->aggregation->monthly($property, $month);
        }

        $io->text($this->translator->trans('console.aggregate.done', [
            '%days%' => $days,
            '%written%' => $written,
        ]));
    }

    private function day(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false === $day ? throw new \InvalidArgumentException(\sprintf('"%s" ist kein Tag im Format JJJJ-MM-TT.', $value)) : $day;
    }
}
