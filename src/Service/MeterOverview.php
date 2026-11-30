<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingPeriod;
use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Unit;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\ValueObject\ChainDefect;
use App\ValueObject\RoomConsumption;
use App\ValueObject\RoomDevices;

/**
 * Die Erfassungsgeräte einer Einheit, nach Räumen sortiert und auf Widersprüche geprüft.
 *
 * Alles wird geladen und dann zugeordnet. Ein Zugriff je Raum ergäbe bei zwölf Räumen
 * zwölf Abfragen für eine Übersichtsseite; die Geräte einer Wohnung sind eine Handvoll und
 * passen in eine Abfrage.
 *
 * Gerechnet wird hier nicht. Die Summe kommt aus `ConsumptionTotals`, die Widersprüche
 * aus `DeviceChain` — beides Klassen ohne Datenbank, damit die Regeln prüfbar bleiben. Diese
 * Klasse besorgt nur, was sie brauchen.
 */
final readonly class MeterOverview
{
    public function __construct(
        private MeterDeviceRepository $devices,
        private MeterReadingRepository $readings,
        private DeviceHistoryRepository $changes,
        private RoomRepository $rooms,
        private DeviceChain $chain,
        private ConsumptionTotals $totals,
    ) {
    }

    /**
     * Die Räume einer Einheit mit ihren Geräten — die Unzugeordneten am Ende.
     *
     * @return list<RoomDevices>
     */
    public function forUnit(Unit $unit): array
    {
        $byRoom = $this->groupByRoom($this->devices->findForUnit($unit));
        $changes = $this->changesByRoom($unit);
        $entries = [];

        foreach ($this->rooms->findForUnit($unit) as $room) {
            $key = (int) $room->getId();
            $devices = $byRoom[$key] ?? [];
            $entries[] = new RoomDevices($room, $this->chain->ordered($devices), $this->chain->defectsIn($devices, $changes[$key] ?? []));
            unset($byRoom[$key]);
        }

        // Was übrig bleibt, hängt an keinem Raum dieser Einheit. Es bleibt gültig und
        // erscheint gesammelt — geprüft wird es nicht: Ohne Raum gibt es keine Kette.
        $unassigned = $byRoom[0] ?? [];

        if ([] !== $unassigned) {
            $entries[] = new RoomDevices(null, $this->chain->ordered($unassigned), []);
        }

        return $entries;
    }

    /**
     * Alle Widersprüche einer Einheit auf einmal — für den Hinweis auf der Übersicht.
     *
     * @return list<ChainDefect>
     */
    public function defectsFor(Unit $unit): array
    {
        $defects = [];

        foreach ($this->forUnit($unit) as $entry) {
            foreach ($entry->defects as $defect) {
                $defects[] = $defect;
            }
        }

        return $defects;
    }

    /**
     * Der Verbrauch einer Periode, je Raum und Geräteart summiert.
     *
     * @return list<RoomConsumption>
     */
    public function consumptionIn(BillingPeriod $period): array
    {
        return $this->totals->perRoom($this->readings->findForPeriod($period));
    }

    /**
     * @param list<MeterDevice> $devices
     *
     * @return array<int, list<MeterDevice>>
     */
    private function groupByRoom(array $devices): array
    {
        $byRoom = [];

        foreach ($devices as $device) {
            $byRoom[(int) $device->getRoom()?->getId()][] = $device;
        }

        return $byRoom;
    }

    /**
     * @return array<int, list<DeviceHistory>>
     */
    private function changesByRoom(Unit $unit): array
    {
        $byRoom = [];

        foreach ($this->changes->findForUnit($unit) as $change) {
            $byRoom[(int) $change->getRoom()?->getId()][] = $change;
        }

        return $byRoom;
    }
}
