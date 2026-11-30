<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Enum\OverrideEnding;

/**
 * Rechnet aus, wann eine Auszeit endet.
 *
 * Ohne Datenbank und ohne Uhr. Der Beginn kommt herein, das Ende geht hinaus; damit
 * lassen sich „bis morgen früh" und die Nacht der Zeitumstellung prüfen, ohne zu warten.
 *
 * Gerechnet wird in der Zeitzone des Objekts. „Morgen früh um sieben" meint sieben Uhr
 * dort. In UTC gerechnet läge das Ende um den Abstand zu UTC daneben, und die Wohnung
 * bliebe entsprechend länger kalt.
 */
final readonly class OverridePeriod
{
    public function __construct(
        private SettingService $settings,
    ) {
    }

    /**
     * Das Ende einer Auszeit — oder `null`, wenn die Angabe nicht reicht.
     *
     * @param ?int $minutes Dauer in Minuten, für `OverrideEnding::Duration`
     * @param ?\DateTimeImmutable $moment fester Zeitpunkt, für `OverrideEnding::Moment`
     */
    public function endOf(
        Property $property,
        \DateTimeImmutable $from,
        OverrideEnding $ending,
        ?int $minutes = null,
        ?\DateTimeImmutable $moment = null,
    ): ?\DateTimeImmutable {
        return match ($ending) {
            OverrideEnding::Duration => null === $minutes || $minutes < 1 ? null : $from->modify(\sprintf('+%d minutes', $minutes)),
            OverrideEnding::Moment => null === $moment || $moment <= $from ? null : $moment,
            OverrideEnding::TomorrowMorning => $this->nextMorning($property, $from),
        };
    }

    /**
     * Der nächste Morgen in der Zeitzone des Objekts.
     *
     * Liegt die Morgenstunde heute noch vor uns, ist sie gemeint — „bis morgen früh" um
     * drei Uhr nachts meint denselben Morgen und nicht den übernächsten Tag.
     */
    private function nextMorning(Property $property, \DateTimeImmutable $from): \DateTimeImmutable
    {
        $zone = new \DateTimeZone($property->getTimezone());
        $local = $from->setTimezone($zone);
        $morning = $local->setTime($this->settings->getInt('override.morning_hour'), 0);

        // Der Tageswechsel läuft über die Ortszeit: Über die Zeitumstellung hinweg hat ein
        // Tag 23 oder 25 Stunden, und „+24 Stunden" träfe dann die falsche Uhrzeit.
        return $morning > $from ? $morning : $morning->modify('+1 day');
    }
}
