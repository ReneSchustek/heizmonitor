<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingPeriod;
use App\Enum\DivergenceVerdict;

/**
 * Die Gegenüberstellung einer Abrechnungsperiode, über alle Räume.
 *
 * Sie ist die Grundlage für eine Rückfrage beim Abrechner — und damit ein Papier, das
 * jemand anderes lesen wird. Es nennt beide Reihen getrennt, die Zeiträume, die
 * Datengrundlage, jede Einschränkung und den Befund. Was es nicht nennt, ist eine Ursache.
 */
final readonly class DivergenceReport
{
    /**
     * @param list<RoomDivergence> $rooms
     */
    public function __construct(
        public BillingPeriod $period,
        public ?BillingPeriod $previous,
        public array $rooms,
        public \DateTimeImmutable $createdAt,
        /** Die Mindestabdeckung in Prozent, unter der kein Vergleich angeboten wird. */
        public int $minimumCoverage,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->rooms;
    }

    /**
     * Ob überhaupt ein Vergleich zustande kam.
     */
    public function hasComparisons(): bool
    {
        return [] !== $this->comparable();
    }

    /**
     * @return list<RoomDivergence>
     */
    public function comparable(): array
    {
        return array_values(array_filter($this->rooms, static fn (RoomDivergence $room): bool => $room->isComparable()));
    }

    /**
     * @return list<RoomDivergence>
     */
    public function refused(): array
    {
        return array_values(array_filter($this->rooms, static fn (RoomDivergence $room): bool => !$room->isComparable()));
    }

    /**
     * Die Räume mit dem stärksten Befund — sie stehen im Bericht oben.
     *
     * @return list<RoomDivergence>
     */
    public function pronounced(): array
    {
        return array_values(array_filter(
            $this->comparable(),
            static fn (RoomDivergence $room): bool => DivergenceVerdict::Pronounced === $room->verdict,
        ));
    }
}
