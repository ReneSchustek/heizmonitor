<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Ein Urlaubszeitraum, der in der Anlage ein- oder ausgetragen wird.
 *
 * Beginn und Ende stehen in der Zeitzone des Objekts. Die Anlage rechnet in
 * Ortszeit; eine UTC-Angabe wäre im Sommer um zwei Stunden verschoben.
 *
 * Austragen nennt denselben Zeitraum. Die Anlage führt eigene Zeiträume, die niemand
 * aus dieser Anwendung angelegt hat. Ausgetragen wird nur der, der hier eingetragen wurde.
 */
final readonly class VacationChange
{
    private function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public float $celsius,
        public bool $withdraw,
    ) {
    }

    public static function enter(\DateTimeImmutable $from, \DateTimeImmutable $until, float $celsius): self
    {
        return new self($from, $until, $celsius, false);
    }

    public static function withdraw(\DateTimeImmutable $from, \DateTimeImmutable $until, float $celsius): self
    {
        return new self($from, $until, $celsius, true);
    }
}
