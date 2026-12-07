<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\PeriodPreset;

/**
 * Ein Zeitraum, über den ausgewertet wird.
 *
 * Der Vorzeitraum gehört zum Zeitraum. Stünde er in der aufrufenden Ansicht, rechnete
 * ihn jede Ansicht anders aus — und zwei Auswertungen derselben Anwendung verglichen
 * gegen zwei verschiedene Vergangenheiten.
 *
 * Der Vorzeitraum eines Monats ist der Vormonat, nicht „dieselbe Anzahl Tage davor".
 * Wer den Februar mit den 28 Tagen vor dem 1. Februar vergleicht, vergleicht ihn mit einem
 * Stück Januar. Bei freier Wahl gibt es keine solche Ordnung; dort ist es der gleich lange
 * Zeitraum unmittelbar davor.
 *
 * Beginn und Ende sind Zeitpunkte mit Zeitzone, das Ende ist ausschließend: Ein Tag
 * reicht von Mitternacht bis Mitternacht des Folgetags, und kein Messwert gehört zu zwei
 * Zeiträumen.
 */
final readonly class AnalysisPeriod
{
    public function __construct(
        public PeriodPreset $preset,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        /** Der Vorzeitraum. `null` nur bei einem Zeitraum, für den es keinen gibt. */
        public ?self $previous = null,
    ) {
    }

    public function seconds(): int
    {
        return $this->until->getTimestamp() - $this->from->getTimestamp();
    }

    /**
     * Derselbe Zeitraum ein Jahr zuvor.
     */
    public function yearBefore(): self
    {
        return new self($this->preset, $this->from->modify('-1 year'), $this->until->modify('-1 year'));
    }

    /**
     * Wie viele Tage der Zeitraum umfasst — angefangene zählen mit.
     *
     * Sie sind der Maßstab der Abdeckung: Ein Monatsmittel aus vier Tagen ist kein
     * Monatsmittel, und ohne diese Zahl sieht man den Unterschied nicht.
     */
    public function days(): int
    {
        return CalendarDays::between($this->from, $this->until);
    }

    /**
     * Der letzte Tag, der noch dazugehört.
     *
     * Für die Anzeige, nicht für die Rechnung. Das Ende ist ausschließend; ein
     * Datumsfeld, das es unverändert zeigt, nennt einen Tag zu viel — und wer die Eingabe
     * so zurückschickt, verlängert den Zeitraum bei jedem Druck auf „Anzeigen" um einen
     * weiteren.
     */
    public function lastDay(): \DateTimeImmutable
    {
        return $this->until->modify('-1 day');
    }

    /**
     * Ob der Zeitraum auf ganzen Tagen liegt. Nur dann tragen die Tageskennzahlen die
     * Auswertung; sonst muss über die Rohdaten gerechnet werden.
     */
    public function coversWholeDays(): bool
    {
        return '00:00:00' === $this->from->format('H:i:s') && '00:00:00' === $this->until->format('H:i:s');
    }

    /**
     * Die Tage des Zeitraums als lokale Mitternachten.
     *
     * Für jede Reihe, die je Tag einen Eintrag hat. Wer sie aus den vorhandenen Werten
     * ableitete, ließe genau die Tage weg, an denen nichts gemessen wurde — und eine Lücke
     * von einer Woche sähe aus wie ein durchgehender Verlauf.
     *
     * @return list<\DateTimeImmutable>
     */
    public function eachDay(\DateTimeZone $zone): array
    {
        $day = $this->from->setTimezone($zone)->setTime(0, 0);
        $last = $this->until->setTimezone($zone);
        $days = [];

        while ($day < $last) {
            $days[] = $day;
            $day = $day->modify('+1 day');
        }

        return $days;
    }

    public function contains(\DateTimeImmutable $moment): bool
    {
        return $moment >= $this->from && $moment < $this->until;
    }

    /**
     * Die Angabe für die Adresszeile — damit ein Ergebnis weitergegeben werden kann.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $query = ['zeitraum' => $this->preset->value];

        if (PeriodPreset::Custom === $this->preset) {
            $query['von'] = $this->from->format('Y-m-d');
            // Nach außen ist das Ende einschließend: Wer „bis 31.03." wählt, meint den
            // 31. März mit. Innen bleibt es ausschließend.
            $query['bis'] = $this->until->modify('-1 day')->format('Y-m-d');
        }

        return $query;
    }
}
