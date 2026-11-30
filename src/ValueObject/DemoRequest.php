<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Der Auftrag, einen Demo-Bestand zu erzeugen.
 *
 * Der Startwert gehört dazu, nicht in eine Zufallsquelle. Derselbe Startwert soll
 * denselben Bestand ergeben — sonst ließe sich keine Auswertung gegen einen erwarteten Wert
 * prüfen, und ein Fehler in der Verdichtung sähe aus wie eine andere Zufallszahl.
 *
 * Der Zeitraum reicht bis jetzt. Ein Bestand, der gestern Abend aufhört, sieht aus wie
 * eine Anlage, die seit gestern nichts mehr meldet — und die Anwendung sagt das dann auch,
 * zu Recht. Der letzte Tag ist angebrochen, genau wie in einer laufenden Installation.
 */
final readonly class DemoRequest
{
    /** Der Takt der Messreihe in Minuten. Beispielwert. */
    public const int STEP_MINUTES = 15;

    public function __construct(
        public int $seed,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
        if ($until <= $from) {
            throw new \InvalidArgumentException('Der Zeitraum eines Demo-Bestands endet nach seinem Beginn.');
        }
    }

    /**
     * Der Auftrag über eine Anzahl Jahre, endend im Augenblick.
     */
    public static function forYears(int $seed, int $years, \DateTimeImmutable $now): self
    {
        return new self($seed, self::midnight($now)->modify(\sprintf('-%d years', max(1, $years))), self::onStep($now));
    }

    /**
     * Der Auftrag über eine Anzahl Tage — der kurze Weg für eine Prüfung.
     */
    public static function forDays(int $seed, int $days, \DateTimeImmutable $now): self
    {
        return new self($seed, self::midnight($now)->modify(\sprintf('-%d days', max(1, $days))), self::onStep($now));
    }

    /**
     * Der Anfang ist immer Mitternacht: Die Verdichtung rechnet in ganzen Tagen.
     */
    private static function midnight(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTime(0, 0);
    }

    /**
     * Das Ende liegt auf dem Takt der Reihe — ein angebrochener Schritt wäre keiner.
     */
    private static function onStep(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTime((int) $moment->format('G'), intdiv((int) $moment->format('i'), self::STEP_MINUTES) * self::STEP_MINUTES);
    }

    public function days(): int
    {
        return max(1, (int) $this->from->diff($this->until)->days);
    }
}
