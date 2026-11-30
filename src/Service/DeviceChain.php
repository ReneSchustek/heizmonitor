<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Enum\ChainDefectKind;
use App\ValueObject\ChainDefect;

/**
 * Die Abfolge der Erfassungsgeräte eines Raums und ihre Widersprüche.
 *
 * Ein Wechsel ist etwas anderes als zwei Heizkörper. Aus zwei Zeiträumen allein geht
 * nicht hervor, ob das zweite Gerät das erste ersetzt hat oder ob der Raum schlicht zwei
 * hat. Deshalb werden zwei Dinge getrennt geprüft:
 *
 * - Dokumentierte Wechsel — hier ist die Nachfolge behauptet, und Ausbau- und
 *   Einbautag müssen aneinander anschließen. Tun sie es nicht, ist das ein Widerspruch,
 *   ganz gleich in welche Richtung.
 * - Vermutete Nachfolgen — ein ausgebautes Gerät und das nächste, das danach eingebaut
 *   wurde. Gemeldet wird nur die Lücke: Tage, an denen der Raum kein
 *   Gerät hatte, sind ein Widerspruch, gleich ob jemand den Wechsel eingetragen hat. Eine
 *   Überlappung dagegen ist ohne Tauschprotokoll nicht von einem zweiten Heizkörper zu
 *   unterscheiden — sie hier zu melden hieße, jedem Raum mit zwei Heizkörpern einen Fehler
 *   zu bescheinigen.
 *
 * Geglättet wird nichts. Ob der Ausbautag oder der Einbautag falsch eingetragen ist,
 * weiß nur der Mensch mit der Abrechnung in der Hand.
 *
 * Die Klasse kennt keine Datenbank. Sie bekommt Geräte und Tauschprotokolle.
 */
final readonly class DeviceChain
{
    /**
     * Alle Widersprüche in den Geräten eines Raums.
     *
     * @param list<MeterDevice>  $devices die Geräte eines Raums, beliebiger Reihenfolge
     * @param list<DeviceHistory> $changes die Tauschprotokolle desselben Raums
     *
     * @return list<ChainDefect>
     */
    public function defectsIn(array $devices, array $changes): array
    {
        $defects = [];

        foreach ($changes as $change) {
            $defect = $this->defectOfChange($change);

            if ($defect instanceof ChainDefect) {
                $defects[] = $defect;
            }
        }

        foreach ($this->assumedSuccessions($devices, $changes) as [$earlier, $later]) {
            $defects[] = new ChainDefect(
                ChainDefectKind::Gap,
                $earlier->getRoom() ?? $later->getRoom(),
                $earlier,
                $later,
                $earlier->getRemovedOn(),
                $later->getInstalledOn(),
                false,
            );
        }

        return $defects;
    }

    /**
     * Die Geräte eines Raums als Kette: nach Einbautag, die ohne Einbautag zuerst.
     *
     * Das ist die Reihenfolge des Zeitstrahls. Ein Gerät ohne Einbautag gilt als seit jeher
     * eingebaut und steht deshalb vorn.
     *
     * @param list<MeterDevice> $devices
     *
     * @return list<MeterDevice>
     */
    public function ordered(array $devices): array
    {
        usort($devices, static fn (MeterDevice $left, MeterDevice $right): int => [
            $left->getInstalledOn()?->format('Y-m-d') ?? '',
            $left->getNumber(),
        ] <=> [
            $right->getInstalledOn()?->format('Y-m-d') ?? '',
            $right->getNumber(),
        ]);

        return $devices;
    }

    /**
     * Der Widerspruch eines dokumentierten Wechsels — Ausbau und Einbau müssen sich treffen.
     *
     * Ein offenes Ende ist dabei eine Überlappung und keine Auslassung: Ein Gerät ohne
     * Ausbautag gilt als weiterhin in Betrieb und zählt neben seinem Nachfolger weiter.
     */
    private function defectOfChange(DeviceHistory $change): ?ChainDefect
    {
        $removed = $change->getRemovedDevice();
        $installed = $change->getInstalledDevice();
        $end = $removed->getRemovedOn();
        $start = $installed->getInstalledOn();

        if (!$end instanceof \DateTimeImmutable || !$start instanceof \DateTimeImmutable) {
            // Mindestens ein Ende ist offen. Beide Geräte zählen damit gemeinsam — vom
            // Einbau des Nachfolgers (oder von jeher) bis zum Ausbau des Vorgängers (oder
            // auf Dauer).
            return new ChainDefect(ChainDefectKind::Overlap, $change->getRoom(), $removed, $installed, $start, $end, true);
        }

        if ($start > $end) {
            return new ChainDefect(ChainDefectKind::Gap, $change->getRoom(), $removed, $installed, $end, $start, true);
        }

        if ($start < $end) {
            return new ChainDefect(ChainDefectKind::Overlap, $change->getRoom(), $removed, $installed, $start, $end, true);
        }

        return null;
    }

    /**
     * Die Paare, die eine Nachfolge nahelegen, ohne dass jemand sie eingetragen hat.
     *
     * Ein Gerät legt eine Nachfolge nahe, sobald es ausgebaut wurde und in demselben Raum
     * ein Gerät derselben Art danach eingebaut wurde. Fällt der Einbau auf den Ausbautag,
     * schließen die Zeiträume lückenlos an und es gibt nichts zu melden.
     *
     * @param list<MeterDevice>  $devices
     * @param list<DeviceHistory> $changes
     *
     * @return list<array{MeterDevice, MeterDevice}>
     */
    private function assumedSuccessions(array $devices, array $changes): array
    {
        $documented = [];

        foreach ($changes as $change) {
            $documented[spl_object_id($change->getRemovedDevice())] = true;
        }

        $pairs = [];

        foreach ($devices as $earlier) {
            $end = $earlier->getRemovedOn();

            if (!$end instanceof \DateTimeImmutable || isset($documented[spl_object_id($earlier)])) {
                continue;
            }

            $successor = $this->successorOf($earlier, $end, $devices);

            if ($successor instanceof MeterDevice) {
                $pairs[] = [$earlier, $successor];
            }
        }

        return $pairs;
    }

    /**
     * Das Gerät, das nach dem Ausbau als Erstes eingebaut wurde — gleiche Art vorausgesetzt.
     *
     * Nur Geräte, die nach dem Ausbautag anfangen, kommen in Frage. Ein früher oder am
     * selben Tag eingebautes liefe entweder parallel — und parallel ist ohne Tauschprotokoll
     * ein zweiter Heizkörper — oder es schließt lückenlos an.
     *
     * @param list<MeterDevice> $devices
     */
    private function successorOf(MeterDevice $earlier, \DateTimeImmutable $end, array $devices): ?MeterDevice
    {
        $successor = null;
        $nearest = null;

        foreach ($devices as $candidate) {
            $start = $candidate->getInstalledOn();

            if ($candidate === $earlier || $candidate->getKind() !== $earlier->getKind()) {
                continue;
            }

            if (!$start instanceof \DateTimeImmutable || $start <= $end) {
                continue;
            }

            if (!$nearest instanceof \DateTimeImmutable || $start < $nearest) {
                $successor = $candidate;
                $nearest = $start;
            }
        }

        return $successor;
    }
}
