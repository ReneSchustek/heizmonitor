<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Port\Dto\DeviceCandidate;
use App\Repository\SmartHomeDeviceRepository;
use App\ValueObject\CapabilityChange;
use App\ValueObject\DeviceRename;
use App\ValueObject\DeviceSyncReport;
use Symfony\Component\Clock\ClockInterface;

/**
 * Der Abgleich zwischen dem, was die Anlage meldet, und dem, was übernommen ist.
 *
 * Gelöscht wird nie. Ein Gerät, das nicht mehr gemeldet wird, kann leere Batterien
 * haben, getauscht oder abgemeldet worden sein. Von außen sehen alle drei Fälle gleich
 * aus; ein selbsttätiges Löschen nähme beim ersten davon eine Messreihe mit.
 *
 * Fähigkeiten werden übernommen, Namen vorgeschlagen. Was ein Gerät kann, bestimmt das
 * Gerät — dagegen zu entscheiden hieße, Steuerbefehle ins Leere zu schicken. Wie es heißt,
 * hat dagegen jemand entschieden, und das bleibt so, bis er es anders will.
 */
final readonly class DeviceSynchronisation
{
    public function __construct(
        private ProviderRegistry $providers,
        private SmartHomeDeviceRepository $devices,
        private ClockInterface $clock,
    ) {
    }

    public function synchronise(SmartHomeConnection $connection): DeviceSyncReport
    {
        $known = $this->devices->findForByExternalId($connection);
        $candidates = $this->providers->for($connection)->discover();

        $appeared = [];
        $renamed = [];
        $changed = [];

        foreach ($candidates as $candidate) {
            $device = $known[$candidate->externalId] ?? null;

            if (null === $device) {
                $appeared[] = $candidate;

                continue;
            }

            $renamed = [...$renamed, ...$this->noteName($device, $candidate)];
            $changed = [...$changed, ...$this->applyCapabilities($device, $candidate)];

            $device->setFirmware($candidate->firmware);
            $device->setTargetRange($candidate->targetRange);
            $device->setUnknownCapabilities($candidate->unknown);
            $device->reportedAt($this->clock->now());
        }

        $missing = $this->markMissing($known, $candidates);

        $this->devices->saveAll(array_values($known));

        return new DeviceSyncReport($appeared, $missing, $renamed, $changed);
    }

    /**
     * @return list<DeviceRename>
     */
    private function noteName(SmartHomeDevice $device, DeviceCandidate $candidate): array
    {
        $device->noteProviderName($candidate->name);

        if ($device->isNameOverridden() || $device->getName() === $candidate->name) {
            return [];
        }

        return [new DeviceRename($device, $candidate->name)];
    }

    /**
     * @return list<CapabilityChange>
     */
    private function applyCapabilities(SmartHomeDevice $device, DeviceCandidate $candidate): array
    {
        $before = $device->capabilities();
        $added = array_values(array_filter(
            $candidate->capabilities,
            static fn (Capability $capability): bool => !\in_array($capability, $before, true),
        ));
        $removed = array_values(array_filter(
            $before,
            static fn (Capability $capability): bool => !\in_array($capability, $candidate->capabilities, true),
        ));

        if ([] === $added && [] === $removed) {
            return [];
        }

        array_walk($added, static function (Capability $capability) use ($device): void {
            $device->addCapability($capability);
        });
        array_walk($removed, static function (Capability $capability) use ($device): void {
            $device->removeCapability($capability);
        });

        return [new CapabilityChange($device, $added, $removed)];
    }

    /**
     * @param array<string, SmartHomeDevice> $known
     * @param list<DeviceCandidate>          $candidates
     *
     * @return list<SmartHomeDevice>
     */
    private function markMissing(array $known, array $candidates): array
    {
        $reported = array_map(static fn (DeviceCandidate $candidate): string => $candidate->externalId, $candidates);
        $missing = [];

        foreach ($known as $externalId => $device) {
            if (\in_array($externalId, $reported, true)) {
                continue;
            }

            $device->notReported();
            $missing[] = $device;
        }

        return $missing;
    }
}
