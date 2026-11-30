<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\Room;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;

/**
 * Der Ausschnitt, den jemand sehen will.
 *
 * Ohne Filter zeigt die Übersicht die offenen der letzten Wochen. Eine Liste, die mit
 * allem beginnt, was jemals auffiel, beantwortet die einzige wichtige Frage nicht: Was
 * stimmt gerade nicht?
 */
final readonly class AnomalyFilter
{
    /** So weit zurück reicht der voreingestellte Zeitraum, in Tagen: ein Monat. */
    public const int DEFAULT_DAYS = 30;

    public function __construct(
        public ?AnomalyState $state = null,
        public ?FindingSeverity $severity = null,
        public ?Room $room = null,
        public int $days = self::DEFAULT_DAYS,
    ) {
    }

    /**
     * Der Beginn des Zeitraums — leer, wenn alles gezeigt werden soll.
     */
    public function since(\DateTimeImmutable $now): ?\DateTimeImmutable
    {
        return $this->days > 0 ? $now->modify(\sprintf('-%d days', $this->days)) : null;
    }

    /**
     * Ob überhaupt eingegrenzt wurde — sonst braucht es keinen Hinweis zum Zurücksetzen.
     */
    public function narrows(): bool
    {
        return null !== $this->state
            || null !== $this->severity
            || $this->room instanceof Room
            || self::DEFAULT_DAYS !== $this->days;
    }
}
