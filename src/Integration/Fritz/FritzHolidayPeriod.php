<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

/**
 * Ein Urlaubszeitraum in der Schreibweise der Box.
 *
 * Minuten seit Jahresbeginn, nur volle Stunden, ohne Jahr. Der 29. Februar zählt
 * immer mit; der 1. März ist also auch in einem Gemeinjahr Tag 61. Ein Ende vor dem Beginn
 * heißt: über den Jahreswechsel.
 *
 * Gerundet wird nach innen. Der Beginn rückt auf die nächste volle Stunde, das Ende auf
 * die volle Stunde davor. Wer um 7:30 Uhr losfährt, hat bis 8 Uhr noch warm; wer um 18:30
 * Uhr zurückkommt, findet die Wohnung seit 18 Uhr im eigenen Zeitplan der Box.
 */
final readonly class FritzHolidayPeriod
{
    private const int MINUTES_PER_HOUR = 60;
    private const int MINUTES_PER_DAY = 1440;

    /** Ein Schaltjahr: So zählt die Box die Tage, gleich welches Jahr gerade ist. */
    private const int LEAP_YEAR = 2000;

    private function __construct(
        public int $startTime,
        public int $endTime,
    ) {
    }

    /**
     * Der Zeitraum, den die Box annimmt — oder `null`, wenn keiner übrig bleibt.
     *
     * Nach dem Runden kann unter einer Stunde nichts stehen bleiben. Ab einem Jahr ist ein
     * Zeitraum ohne Jahreszahl nicht mehr eindeutig: Beginn und Ende fielen aufeinander.
     */
    public static function between(\DateTimeImmutable $from, \DateTimeImmutable $until): ?self
    {
        $start = self::hourAtOrAfter($from);
        $end = self::hourAtOrBefore($until);

        if ($end <= $start || $end >= $start->modify('+1 year')) {
            return null;
        }

        return new self(self::minutesOf($start), self::minutesOf($end));
    }

    /**
     * Ein Zeitraum, wie die Box ihn meldet. `null`, wenn die Angaben fehlen.
     *
     * @param array<mixed> $period
     */
    public static function fromBox(array $period): ?self
    {
        $start = $period['startTime'] ?? null;
        $end = $period['endTime'] ?? null;

        return \is_int($start) && \is_int($end) ? new self($start, $end) : null;
    }

    public function equals(self $other): bool
    {
        return $this->startTime === $other->startTime && $this->endTime === $other->endTime;
    }

    /**
     * @return array{startTime: int, endTime: int, deleteAfterEndActive: bool}
     */
    public function toBox(): array
    {
        // Die Box sieht ein Löschen nach dem Ende vor, führt es aber nicht aus. Ausgetragen
        // wird deshalb von hier; das Feld steht auf „aus", damit sich niemand darauf verlässt.
        return ['startTime' => $this->startTime, 'endTime' => $this->endTime, 'deleteAfterEndActive' => false];
    }

    private static function hourAtOrAfter(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        $hour = self::fullHour($moment);

        return $hour < $moment ? $hour->modify('+1 hour') : $hour;
    }

    private static function hourAtOrBefore(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return self::fullHour($moment);
    }

    private static function fullHour(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTime((int) $moment->format('G'), 0);
    }

    private static function minutesOf(\DateTimeImmutable $moment): int
    {
        // Nur der Tag im Jahr zählt; die Zone dieses Hilfswerts spielt keine Rolle.
        $day = (new \DateTimeImmutable('today', new \DateTimeZone('UTC')))
            ->setDate(self::LEAP_YEAR, (int) $moment->format('n'), (int) $moment->format('j'));

        return (int) $day->format('z') * self::MINUTES_PER_DAY + (int) $moment->format('G') * self::MINUTES_PER_HOUR;
    }
}
