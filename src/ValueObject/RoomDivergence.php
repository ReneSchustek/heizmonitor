<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\ComparisonRefusal;
use App\Enum\DivergenceVerdict;

/**
 * Eigene Messung und fremde Abrechnung eines Raums, nebeneinander.
 *
 * Das ist der Gegenstand des Projekts — und die Stelle, an der der größte Fehler
 * naheliegt: aus zwei Zahlen eine dritte zu machen. Hier geschieht das nicht. Verglichen
 * werden Veränderungsraten: Jede Reihe wird mit sich selbst verglichen, nie mit der
 * anderen. Die Aussage lautet „meine Heizaktivität stieg um 8 %, der abgerechnete Verbrauch
 * um 105 %" — sie lautet nicht „laut meiner Messung hätten es X Einheiten sein müssen".
 *
 * Die Abweichung ist eine Differenz zweier Prozentsätze, keine Umrechnung. Sie steht in
 * Prozentpunkten und trägt keine Einheit einer der beiden Größen.
 *
 * Ohne tragfähige Grundlage kein Vergleich. Zu geringe Abdeckung, keine Vorperiode,
 * keine Ablesung oder keine Messung — dann steht hier der Grund und keine Zahl.
 */
final readonly class RoomDivergence
{
    public function __construct(
        public HeatingActivity $activity,
        public ?HeatingActivity $previousActivity,
        public ?ConsumptionCell $consumption,
        public ?ConsumptionCell $previousConsumption,
        public ?ComparisonRefusal $refusal,
        public ?DivergenceVerdict $verdict,
        /**
         * Ab wie viel Prozent Unterschied zwei Periodenlängen als ungleich gelten; die Vorgabe
         * ist die von `billing.period_length_tolerance`.
         */
        public int $lengthTolerance = 10,
        /** Die Schwellen in Prozentpunkten, an denen der Befund gemessen wurde. */
        public ?int $noticeableFrom = null,
        public ?int $pronouncedFrom = null,
    ) {
    }

    public function room(): Room
    {
        return $this->activity->room;
    }

    public function isComparable(): bool
    {
        return null === $this->refusal;
    }

    /**
     * Die Veränderung der eigenen Heizaktivität in Stunden — mit sich selbst verglichen.
     */
    public function activityChange(): Change
    {
        return new Change($this->previousActivity?->hours(), $this->activity->hours());
    }

    /**
     * Die Veränderung des abgerechneten Verbrauchs — mit sich selbst verglichen.
     */
    public function consumptionChange(): Change
    {
        return new Change(
            $this->previousConsumption?->total?->asNumber(),
            $this->consumption?->total?->asNumber(),
        );
    }

    /**
     * Der Abstand der beiden Veränderungsraten in Prozentpunkten.
     *
     * Keine Umrechnung. Beide Prozentsätze entstehen innerhalb ihrer eigenen Reihe; ihre
     * Differenz trägt weder Stunden noch Verbrauchseinheiten, sondern Prozentpunkte.
     */
    public function divergence(): ?float
    {
        $activity = $this->activityChange()->percent();
        $consumption = $this->consumptionChange()->percent();

        return null === $activity || null === $consumption ? null : $consumption - $activity;
    }

    /**
     * Ob in den Vergleich ein geschätzter Verbrauch eingegangen ist.
     */
    public function isEstimated(): bool
    {
        return true === $this->consumption?->estimated || true === $this->previousConsumption?->estimated;
    }

    /**
     * Ob in einer der beiden Perioden ein Gerät getauscht wurde.
     */
    public function hasDeviceChange(): bool
    {
        return true === $this->consumption?->deviceChange || true === $this->previousConsumption?->deviceChange;
    }

    /**
     * Ob die beiden Perioden nennenswert unterschiedlich lang sind — eine harmlose
     * Erklärung, die dann ausdrücklich danebengehört.
     *
     * Ein Schalttag ist kein Unterschied. Ohne Toleranz stünde der Hinweis an fast
     * jedem Vergleich, weil 366 gegen 365 Tage bereits eine Abweichung ist; nach dem
     * dritten Mal liest ihn niemand mehr. Die Schwelle ist dieselbe wie im
     * Verbrauchsvergleich — zwei Zahlen für dieselbe Frage wären eine zu viel.
     */
    public function lengthsDiffer(): bool
    {
        $previous = $this->previousConsumption;
        $current = $this->consumption;

        if (null === $previous || null === $current) {
            return false;
        }

        $longest = max($current->days(), $previous->days());

        return $longest > 0
            && abs($current->days() - $previous->days()) / $longest * 100 > $this->lengthTolerance;
    }
}
