<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\PropertyRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Zeigt, was die Steuerung getan hat.
 *
 * Ein Teilfehler steht als Teilfehler da. „Vier erfolgreich, einer gescheitert" ist die
 * Auskunft, die jemandem weiterhilft; „fertig" ist es nicht.
 */
#[AsCommand(name: 'app:control:status', description: 'Zeigt offene und abgeschlossene Steueraktionen.')]
final class ControlStatusCommand
{
    /** So viele Aktionen ohne Auswahl. Mehr liest ohnehin niemand auf einmal. */
    private const int LIMIT = 20;

    public function __construct(
        private readonly PropertyRepository $properties,
        private readonly ControlCommandGroupRepository $groups,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nur diese Aktion, über ihre Kennung')]
        ?int $group = null,
    ): int {
        if (null !== $group) {
            return $this->single($io, $group);
        }

        $properties = $this->properties->findAll();

        if ([] === $properties) {
            $io->warning($this->translator->trans('console.control_status.no_property'));

            return Command::SUCCESS;
        }

        foreach ($properties as $property) {
            $io->section($property->getName());
            $groups = $this->groups->findLatest($property, self::LIMIT);

            if ([] === $groups) {
                $io->text($this->translator->trans('console.control_status.none'));

                continue;
            }

            foreach ($groups as $entry) {
                $this->describe($io, $entry);
            }
        }

        return Command::SUCCESS;
    }

    private function single(SymfonyStyle $io, int $id): int
    {
        $group = $this->groups->find($id);

        if (null === $group) {
            $io->error($this->translator->trans('console.control_status.unknown', ['%id%' => $id]));

            return Command::INVALID;
        }

        $this->describe($io, $group);

        return Command::SUCCESS;
    }

    private function describe(SymfonyStyle $io, ControlCommandGroup $group): void
    {
        // Der Zeitpunkt folgt der Sprache: Ein festes d.m.Y stünde in einer englischen
        // Ausgabe als deutsches Datum.
        $io->text($this->translator->trans('console.control_status.line', [
            '%id%' => (int) $group->getId(),
            '%moment%' => $this->moment($group->getCreatedAt()),
            '%operation%' => $this->translator->trans($group->getOperation()->label()),
            '%state%' => $this->translator->trans($group->getState()->label()),
            '%reason%' => $group->getReason(),
        ]));

        foreach ($group->getCommands() as $command) {
            $io->text('    '.$this->describeCommand($command));
        }
    }

    private function describeCommand(ControlCommand $command): string
    {
        return \sprintf(
            '%s: %s%s',
            $command->getDevice()->getName(),
            $this->translator->trans($command->getState()->label()),
            null === $command->getProblem() ? '' : ' — '.$command->getProblem(),
        );
    }

    /**
     * Ein Zeitpunkt in der Sprache der Ausgabe.
     */
    private function moment(\DateTimeImmutable $moment): string
    {
        $formatter = new \IntlDateFormatter(
            $this->translator->getLocale(),
            \IntlDateFormatter::MEDIUM,
            \IntlDateFormatter::SHORT,
        );

        $formatted = $formatter->format($moment);

        return false === $formatted ? '' : $formatted;
    }
}
