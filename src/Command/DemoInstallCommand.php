<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use App\ValueObject\DemoRequest;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Legt einen vollständigen Demo-Bestand an.
 *
 * Er weigert sich, wenn echte Daten da sind. Ein erfundener Bestand neben einem echten
 * sieht aus wie ein zweites Objekt und lässt sich hinterher nur von Hand auseinanderhalten.
 * Wer es trotzdem will, sagt es ausdrücklich.
 *
 * Derselbe Startwert ergibt denselben Bestand. Das ist keine Spielerei: Nur so lässt
 * sich eine Auswertung gegen einen erwarteten Wert prüfen.
 */
#[AsCommand(name: 'app:demo:install', description: 'Legt einen vollständigen Demo-Bestand mit Messdaten an.')]
final class DemoInstallCommand
{
    public function __construct(
        private readonly DemoInstaller $installer,
        private readonly DemoRemoval $removal,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Der Startwert. Derselbe Startwert ergibt denselben Bestand.')]
        int $seed = 1,
        #[Option(description: 'Über wie viele Jahre Messdaten entstehen')]
        int $years = 2,
        #[Option(description: 'Über wie viele Tage stattdessen — für einen kurzen Bestand')]
        int $days = 0,
        #[Option(description: 'Auch dann anlegen, wenn echte Daten vorhanden sind')]
        bool $force = false,
    ): int {
        if ($this->installer->hasRealData() && !$force) {
            $io->error($this->translator->trans('console.demo_install.real_data'));

            return Command::FAILURE;
        }

        // Ein zweiter Lauf ersetzt den ersten. Zwei Demo-Bestände nebeneinander wären
        // zweimal dieselbe Wohnung.
        if ($this->removal->exists()) {
            $io->note($this->translator->trans('console.demo_install.replaced'));
            $this->removal->remove();
        }

        $now = $this->clock->now();
        $request = $days > 0 ? DemoRequest::forDays($seed, $days, $now) : DemoRequest::forYears($seed, $years, $now);
        $io->writeln($this->translator->trans('console.demo_install.building', [
            '%days%' => $request->days(),
            '%from%' => $request->from->format('Y-m-d'),
        ]));

        $property = $this->installer->install($request);

        $io->success($this->translator->trans('console.demo_install.done', [
            '%property%' => $property->getName(),
            '%seed%' => $seed,
        ]));
        $io->writeln($this->translator->trans('console.demo_install.removal_hint'));

        return Command::SUCCESS;
    }
}
