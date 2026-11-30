<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Welches Hochrechnungsverfahren in dieser Wohnung bisher am nächsten lag.
 *
 * Das ist eine Beobachtung und keine Empfehlung. Bei zwei Perioden sagt sie nichts: Zwei
 * Winter unterscheiden sich stärker voneinander als zwei Verfahren. Die Anwendung spricht
 * das aus, statt eine Rangfolge hinzustellen, die wie ein Urteil aussieht.
 *
 * Geprüft wird nur, was festgehalten wurde. Eine Periode, die abgeschlossen wurde, bevor
 * die Anwendung mitschrieb, taucht hier nicht auf — nachträglich zu rechnen, was ein
 * Verfahren damals gesagt hätte, hieße den Zwischenstand von damals zu erfinden.
 */
final readonly class ForecastReview
{
    /**
     * Unter dieser Zahl geprüfter Perioden ist die Beobachtung ohne Aussage.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    public const int MEANINGFUL_PERIODS = 3;

    /**
     * @param list<MethodScore> $scores die geprüften Verfahren, das genaueste zuerst
     */
    public function __construct(
        public array $scores,
        /** Wie viele abgeschlossene Perioden Einträge beigesteuert haben. */
        public int $periodsExamined,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->scores;
    }

    public function closest(): ?MethodScore
    {
        return $this->scores[0] ?? null;
    }

    public function isMeaningful(): bool
    {
        return $this->periodsExamined >= self::MEANINGFUL_PERIODS;
    }
}
