<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Anomaly;
use App\Enum\FindingSeverity;

/**
 * Der Überblick über einen Ausschnitt: wie viele, wie schwer, wann.
 *
 * Zahlen vor Liste. Eine Liste mit sechzig Zeilen sagt weniger als „drei kritisch, sieben
 * auffällig"; erst danach will man wissen, welche.
 *
 * Der Verlauf zeigt Tage ohne Auffälligkeit als Null. Eine Kurve, die nur die Tage mit
 * Befund verbindet, sieht aus wie eine dauerhafte Störung.
 */
final readonly class AnomalySummary
{
    /**
     * @param list<Anomaly>              $anomalies der gefilterte Bestand, schwerste zuerst
     * @param array<string, int>         $bySeverity Anzahl je Schweregrad
     * @param list<AnomalyDay>           $perDay    der Verlauf über den Zeitraum
     */
    public function __construct(
        public array $anomalies,
        public array $bySeverity,
        public array $perDay,
        public int $open,
    ) {
    }

    public function total(): int
    {
        return \count($this->anomalies);
    }

    public function countOf(FindingSeverity $severity): int
    {
        return $this->bySeverity[$severity->value] ?? 0;
    }

    /**
     * Die höchste Tageszahl — der Maßstab, gegen den die Säulen gezeichnet werden.
     */
    public function busiestDay(): int
    {
        return array_reduce(
            $this->perDay,
            static fn (int $carry, AnomalyDay $day): int => max($carry, $day->count),
            0,
        );
    }
}
