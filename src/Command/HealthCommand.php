<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\FindingSeverity;
use App\Service\Operations\OperationsOverview;
use App\ValueObject\OperationReading;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Der Zustand der Anwendung für Menschen und für Überwachungswerkzeuge.
 *
 * Der Rückgabewert ist die eigentliche Auskunft. Ein Wächter im Cron liest keine
 * Tabelle; er liest 0, 1 oder 2. Ohne diese Abstufung wäre der Befehl für eine Überwachung
 * wertlos — und eine Überwachung, die nur „läuft" und „läuft nicht" kennt, meldet den
 * stillen Stillstand nie.
 *
 * `--json` gibt dieselben Zahlen ohne Zierrat. Was ein Werkzeug auswertet, darf nicht
 * von der Breite eines Terminals abhängen.
 */
#[AsCommand(name: 'app:health', description: 'Zeigt den Zustand aller Bestandteile. Rückgabewert 0 grün, 1 Warnung, 2 Fehler.')]
final class HealthCommand
{
    /** Alles in Ordnung. */
    private const int GREEN = 0;

    /** Etwas braucht Aufmerksamkeit, arbeitet aber. */
    private const int WARNING = 1;

    /** Etwas arbeitet nicht. */
    private const int ERROR = 2;

    public function __construct(
        private readonly OperationsOverview $overview,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Als JSON ausgeben — für Überwachungswerkzeuge')]
        bool $json = false,
    ): int {
        $readings = $this->overview->readings();
        $worst = $this->overview->worst($readings);

        if ($json) {
            $io->writeln($this->asJson($readings, $worst));

            return $this->exitCode($worst);
        }

        $io->table(
            array_map($this->translator->trans(...), [
                'console.health.column.area',
                'console.health.column.state',
                'console.health.column.value',
                'console.health.column.note',
            ]),
            array_map($this->row(...), $readings),
        );

        return $this->exitCode($worst);
    }

    /**
     * @param list<OperationReading> $readings
     */
    private function asJson(array $readings, FindingSeverity $worst): string
    {
        return json_encode(
            [
                'status' => $worst->value,
                'checks' => array_map(static fn (OperationReading $reading): array => $reading->toArray(), $readings),
            ],
            \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @return array{string, string, string, string}
     */
    private function row(OperationReading $reading): array
    {
        return [
            $this->translator->trans($reading->label()),
            $this->translator->trans('operations.state.'.$reading->severity->value),
            $this->translator->trans($reading->headline),
            null === $reading->note ? '' : $this->translator->trans($reading->note),
        ];
    }

    private function exitCode(FindingSeverity $worst): int
    {
        return match ($worst) {
            FindingSeverity::Critical => self::ERROR,
            FindingSeverity::Remarkable, FindingSeverity::Notice => self::WARNING,
            default => self::GREEN,
        };
    }
}
