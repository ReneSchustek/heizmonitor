<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MeterReading;
use App\ValueObject\Quantity;
use App\ValueObject\RoomConsumption;

/**
 * Die Summenbildung über Gerätewechsel — an genau dieser einen Stelle.
 *
 * Jede Auswertung fragt hier. Der Periodenverbrauch eines Raums in der Ablesungsliste,
 * im Raumdetail, im Jahresvergleich und in der Gegenüberstellung muss dieselbe Zahl sein.
 * Wird sie an vier Stellen gerechnet, weichen zwei davon irgendwann ab, und niemand merkt,
 * welche.
 *
 * Summiert wird je Raum und je Geräteart. Verbrauchseinheiten eines
 * Heizkostenverteilers und Kubikmeter eines Wasserzählers in eine Zahl zu ziehen ergäbe eine
 * Größe ohne Bedeutung; `Quantity` weigert sich dagegen von sich aus.
 *
 * Die Klasse kennt keine Datenbank. Sie bekommt Ablesungen und gibt Summen zurück —
 * damit die Regel, auf die sich jede Zahl der Abrechnung stützt, ohne Fixture und ohne
 * Schema prüfbar bleibt.
 */
final readonly class ConsumptionTotals
{
    /**
     * Die Summen je Raum und Geräteart.
     *
     * Die Reihenfolge folgt der selbst gewählten Raumreihenfolge; die Geräte ohne
     * Raumzuordnung stehen am Ende. Sie wegzulassen wäre die bequeme Art, sie zu verlieren.
     *
     * @param list<MeterReading> $readings
     *
     * @return list<RoomConsumption>
     */
    public function perRoom(array $readings): array
    {
        $totals = array_map($this->sumOf(...), $this->grouped($readings));
        usort($totals, $this->byRoomOrder(...));

        return $totals;
    }

    /**
     * Die Ablesungen, gebündelt nach Raum und Geräteart.
     *
     * Geräte ohne Raum bekommen ein eigenes Bündel je Art — sie werden gesammelt
     * ausgewiesen und nicht auf die Räume verteilt.
     *
     * @param list<MeterReading> $readings
     *
     * @return list<non-empty-list<MeterReading>>
     */
    private function grouped(array $readings): array
    {
        /** @var array<string, non-empty-list<MeterReading>> $groups */
        $groups = [];

        foreach ($readings as $reading) {
            $key = \sprintf('%d|%s', $reading->getRoom()?->getId() ?? 0, $reading->getDevice()->getKind()->value);
            $groups[$key][] = $reading;
        }

        return array_values($groups);
    }

    /**
     * @param non-empty-list<MeterReading> $readings
     */
    private function sumOf(array $readings): RoomConsumption
    {
        $kind = $readings[0]->getDevice()->getKind();
        $total = Quantity::zero($kind->unit());

        foreach ($readings as $reading) {
            $total = $total->plus($reading->getConsumption());
        }

        return new RoomConsumption($readings[0]->getRoom(), $kind, $total, $readings);
    }

    /**
     * Räume in ihrer selbst gewählten Reihenfolge, die Unzugeordneten zuletzt.
     */
    private function byRoomOrder(RoomConsumption $left, RoomConsumption $right): int
    {
        if ($left->isUnassigned() !== $right->isUnassigned()) {
            return $left->isUnassigned() ? 1 : -1;
        }

        return [$left->room?->getPosition(), $left->room?->getName(), $left->kind->value]
            <=> [$right->room?->getPosition(), $right->room?->getName(), $right->kind->value];
    }
}
