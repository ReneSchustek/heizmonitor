<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Port\Dto\DeviceCandidate;

/**
 * Was ein Abgleich gefunden hat.
 *
 * Er berichtet, statt zu entscheiden. Ein Gerät kann umbenannt, umgehängt, getauscht
 * oder abgemeldet worden sein — und keiner dieser Fälle sieht von außen anders aus als der
 * andere. Wer daraus selbsttätig löscht, zerstört bei jedem Batteriewechsel eine
 * Messreihe.
 */
final readonly class DeviceSyncReport
{
    /**
     * @param list<DeviceCandidate>   $appeared neu gefunden, noch nicht übernommen
     * @param list<SmartHomeDevice>   $missing  übernommen, aber nicht mehr gemeldet
     * @param list<DeviceRename>      $renamed  an der Anlage umbenannt
     * @param list<CapabilityChange>  $changed  kann jetzt mehr oder weniger
     */
    public function __construct(
        public array $appeared = [],
        public array $missing = [],
        public array $renamed = [],
        public array $changed = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->appeared && [] === $this->missing && [] === $this->renamed && [] === $this->changed;
    }
}
