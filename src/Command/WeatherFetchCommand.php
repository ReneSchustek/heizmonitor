<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Property;
use App\Repository\PropertyRepository;
use App\Service\WeatherService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Holt Wetterdaten nach.
 *
 * Der nächtliche Lauf holt den Vortag. Dieser Befehl ist der Weg, einen ganzen Zeitraum
 * nachzuladen. So wird ein Vorjahresvergleich auch dann möglich, wenn die Anwendung im
 * betreffenden Zeitraum noch nicht lief.
 *
 * Ohne Koordinaten kein Abruf. Der Standort einer Wohnung ist ein persönliches Datum;
 * er wird am Objekt von Hand eingetragen und nie hergeleitet.
 */
#[AsCommand(name: 'app:weather:fetch', description: 'Holt die Wetterdaten eines Zeitraums nach.')]
final class WeatherFetchCommand
{
    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly WeatherService $weather,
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
    ): int {
        $first = $this->day($from) ?? $this->clock->now()->modify('-1 day')->setTime(0, 0);
        $last = $this->day($to) ?? $first;

        if ($last < $first) {
            $io->error($this->translator->trans('console.weather_fetch.bad_range'));

            return Command::INVALID;
        }

        $properties = $this->properties->findActive();

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.weather_fetch.no_property'));

            return Command::SUCCESS;
        }

        return $this->fetchAll($io, $properties, $first, $last);
    }

    /**
     * @param list<Property> $properties
     */
    private function fetchAll(SymfonyStyle $io, array $properties, \DateTimeImmutable $first, \DateTimeImmutable $last): int
    {
        $failed = false;

        foreach ($properties as $property) {
            $failed = $this->fetchOne($io, $property, $first, $last) || $failed;
        }

        // Ein Fehlschlag wird gemeldet und nicht verschwiegen — aber er ist kein Grund, die
        // übrigen Objekte auszulassen. Teilfehler bleiben Teilfehler.
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return bool ob der Abruf fehlgeschlagen ist
     */
    private function fetchOne(SymfonyStyle $io, Property $property, \DateTimeImmutable $first, \DateTimeImmutable $last): bool
    {
        if (!$property->hasLocation()) {
            $io->writeln($this->translator->trans('console.weather_fetch.no_location', [
                '%property%' => $property->getName(),
            ]));

            return false;
        }

        $written = $this->weather->fetch($property, $first, $last);

        if ($written < 0) {
            $io->warning($this->translator->trans('console.weather_fetch.no_answer', [
                '%property%' => $property->getName(),
            ]));

            return true;
        }

        $io->writeln($this->translator->trans('console.weather_fetch.line', [
            '%property%' => $property->getName(),
            '%count%' => $written,
        ]));

        return false;
    }

    private function day(?string $input): ?\DateTimeImmutable
    {
        if (null === $input) {
            return null;
        }

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $input);

        // Wie die übrigen Befehle: Still den Vortag zu nehmen holte das Falsche und meldete Erfolg.
        return false === $day ? throw new \InvalidArgumentException(\sprintf('"%s" ist kein Tag im Format JJJJ-MM-TT.', $input)) : $day;
    }
}
