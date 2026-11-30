<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\Enum\FindingSeverity;
use App\ValueObject\OperationReading;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Die Betriebsübersicht: alle Prüfungen, in fester Reihenfolge.
 *
 * Sie zählt nicht auf, was sie kennt, sondern was sich meldet. Die Prüfungen tragen ihre
 * Kennung selbst; eine Liste an dieser Stelle wäre die erste, die jemand vergisst, wenn eine
 * weitere dazukommt.
 *
 * Der schlechteste Zustand entscheidet über das Ganze. Viele grüne Zeilen und eine rote
 * ergeben keine grüne Anwendung.
 */
final readonly class OperationsOverview
{
    /**
     * @param iterable<OperationCheck> $checks
     */
    public function __construct(
        #[AutowireIterator('app.operation_check')]
        private iterable $checks,
    ) {
    }

    /**
     * Alle Prüfungen, von oben nach unten.
     *
     * @return list<OperationReading>
     */
    public function readings(): array
    {
        $checks = iterator_to_array($this->checks, false);
        usort($checks, static fn (OperationCheck $left, OperationCheck $right): int => $left->position() <=> $right->position());

        return array_map(static fn (OperationCheck $check): OperationReading => $check->inspect(), $checks);
    }

    /**
     * Der Gesamtzustand — die schlechteste Einzelmeldung.
     *
     * @param ?list<OperationReading> $readings die bereits erhobenen Werte, wenn vorhanden
     */
    public function worst(?array $readings = null): FindingSeverity
    {
        $worst = FindingSeverity::Normal;

        foreach ($readings ?? $this->readings() as $reading) {
            if ($this->rank($reading->severity) > $this->rank($worst)) {
                $worst = $reading->severity;
            }
        }

        return $worst;
    }

    /**
     * Die Bereiche, die den Gesamtzustand bestimmen — die Begründung neben dem Wort.
     *
     * @param list<OperationReading> $readings
     *
     * @return list<OperationReading>
     */
    public function causes(array $readings): array
    {
        $worst = $this->rank($this->worst($readings));

        if (0 === $worst) {
            return [];
        }

        return array_values(array_filter(
            $readings,
            fn (OperationReading $reading): bool => $this->rank($reading->severity) === $worst,
        ));
    }

    /**
     * Der Rang eines Grades. Er steht hier und nicht an der Aufzählung: Für die Reihenfolge
     * in einer Liste ist ein Grad ohne Rang genug, hier braucht es einen.
     */
    private function rank(FindingSeverity $severity): int
    {
        return match ($severity) {
            FindingSeverity::Normal, FindingSeverity::Info => 0,
            FindingSeverity::Notice => 1,
            FindingSeverity::Remarkable => 2,
            FindingSeverity::Critical => 3,
        };
    }
}
