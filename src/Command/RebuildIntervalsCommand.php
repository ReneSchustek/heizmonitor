<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PropertyRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DryRun;
use App\Service\HeatingDetector;
use App\Service\HeatingIntervals;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rechnet Heizintervalle neu.
 *
 * Der Weg nach einer Änderung am Verfahren. Die Intervalle sind abgeleitet; ändert sich
 * eine Regel, sind die alten nach altem Verfahren gerechnet und gehören ersetzt. Die
 * Neuberechnung ist verlustfrei wiederholbar — die Rohdaten bleiben unangetastet.
 */
#[AsCommand(name: 'app:intervals:rebuild', description: 'Rechnet Heizintervalle aus den Messwerten neu.')]
final class RebuildIntervalsCommand
{
    public function __construct(
        private readonly DryRun $dryRun,
        private readonly PropertyRepository $properties,
        private readonly SmartHomeDeviceRepository $devices,
        private readonly HeatingIntervals $intervals,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Erster Tag, als JJJJ-MM-TT; ohne Angabe der Vortag')]
        ?string $from = null,
        #[Option(description: 'Letzter Tag, als JJJJ-MM-TT; ohne Angabe bis jetzt')]
        ?string $to = null,
        #[Option(description: 'Nur dieses Gerät, über seine Kennung')]
        ?int $device = null,
        #[Option(description: 'Nur zeigen, was geschähe — geschrieben wird nichts')]
        bool $dryRun = false,
    ): int {
        if (!$dryRun) {
            return $this->perform($io, $from, $to, $device);
        }

        $io->note($this->translator->trans('console.intervals_rebuild.dry_run'));

        return $this->dryRun->of(fn (): int => $this->perform($io, $from, $to, $device));
    }

    private function perform(
        SymfonyStyle $io,
        #[Option(description: 'Erster Tag, als JJJJ-MM-TT; ohne Angabe der Vortag')]
        ?string $from = null,
        #[Option(description: 'Letzter Tag, als JJJJ-MM-TT; ohne Angabe bis jetzt')]
        ?string $to = null,
        #[Option(description: 'Nur dieses Gerät, über seine Kennung')]
        ?int $device = null,
    ): int {
        $first = $this->day($from) ?? $this->clock->now()->modify('-1 day');
        // Der letzte Tag zählt ganz mit, deshalb ist die Obergrenze der Beginn des Folgetags.
        $last = null === $to ? $this->clock->now() : $this->day($to)?->modify('+1 day');

        if (null !== $last && $last <= $first) {
            $io->error($this->translator->trans('console.intervals_rebuild.bad_range'));

            return Command::INVALID;
        }

        $io->text($this->translator->trans('console.intervals_rebuild.method', [
            '%version%' => HeatingDetector::VERSION,
            '%from%' => $first->format('Y-m-d H:i'),
        ]));

        return null === $device
            ? $this->everything($io, $first, $last)
            : $this->single($io, $device, $first, $last);
    }

    private function everything(SymfonyStyle $io, \DateTimeImmutable $first, ?\DateTimeImmutable $last): int
    {
        $properties = $this->properties->findBy(['active' => true]);

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.intervals_rebuild.no_property'));

            return Command::SUCCESS;
        }

        foreach ($properties as $property) {
            $io->section($property->getName());
            $io->text($this->translator->trans('console.intervals_rebuild.count', [
                '%count%' => $this->intervals->rebuildProperty($property, $first, $last),
            ]));
        }

        return Command::SUCCESS;
    }

    private function single(SymfonyStyle $io, int $id, \DateTimeImmutable $first, ?\DateTimeImmutable $last): int
    {
        $device = $this->devices->find($id);

        if (null === $device) {
            $io->error($this->translator->trans('console.intervals_rebuild.unknown_device', ['%id%' => $id]));

            return Command::INVALID;
        }

        $io->section($device->getName());
        $io->text($this->translator->trans('console.intervals_rebuild.count', [
            '%count%' => $this->intervals->rebuild($device, $first, $last),
        ]));

        return Command::SUCCESS;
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
