<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\OutlierKind;

/**
 * Ein Raum, der in einer Kennzahl aus der Reihe der übrigen Räume fällt.
 *
 * Eine Beobachtung, keine Diagnose. Hier steht, was verglichen wurde, was dabei
 * herauskam und wie weit der Raum vom Median entfernt liegt. Warum das so ist, weiß die
 * Anwendung nicht — ein Bad heizt länger, weil es ein Bad ist, oder weil ein Fenster offen
 * steht. Beides sieht in den Zahlen gleich aus.
 *
 * Der Abstand steht in Vielfachen der mittleren absoluten Abweichung. Er ist damit
 * unabhängig von der Einheit: „vier" heißt bei Stunden dasselbe wie bei Grad.
 */
final readonly class Outlier
{
    public function __construct(
        public Room $room,
        public OutlierKind $kind,
        public float $value,
        /** Der Median der Räume — die Zahl, gegen die verglichen wurde. */
        public float $median,
        /** Der Abstand zum Median in Vielfachen der mittleren absoluten Abweichung. */
        public float $distance,
        /**
         * Wie sich derselbe Raum gegenüber seinem eigenen Vorzeitraum verhalten hat.
         *
         * Nur als Zusatz und nie als Auslöser. In einer kalten Woche verdoppeln alle
         * Räume ihre Heizdauer; wer daraus einen Ausreißer machte, meldete das Wetter.
         */
        public Change $change,
    ) {
    }

    public function isAbove(): bool
    {
        return $this->value > $this->median;
    }

    /**
     * Das Vielfache des Medians — oder nichts, wenn es keines gibt.
     *
     * Ohne Bezugsgröße kein Vielfaches. Heizte der mittlere Raum gar nicht, ist jede
     * Heizdauer „unendlich mal so viel"; das ist keine Auskunft, und dann steht der Wert
     * für sich.
     */
    public function multiple(): ?float
    {
        return $this->kind->comparesAsMultiple() && $this->median > 0.0
            ? $this->value / $this->median
            : null;
    }
}
