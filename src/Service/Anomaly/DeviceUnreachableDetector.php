<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Ein Gerät, das sich länger als erlaubt nicht gemeldet hat.
 *
 * Der einzige Befund, der jede andere Auskunft entwertet. Ein Thermostat ohne Kontakt
 * liefert keine Messwerte; jede Kennzahl darüber ist ab dann eine über die Vergangenheit.
 *
 * Ein Gerät, das noch nie Kontakt hatte, ist kein Ausfall, sondern eines, das gerade
 * eingerichtet wird. Es wird nicht gemeldet.
 */
final readonly class DeviceUnreachableDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::DeviceUnreachable;
    }

    public function detect(AnomalyInput $input): array
    {
        $found = [];

        foreach ($input->devices as $device) {
            $observation = $this->check($input, $device);

            if ($observation instanceof AnomalyObservation) {
                $found[] = $observation;
            }
        }

        return $found;
    }

    private function check(AnomalyInput $input, SmartHomeDevice $device): ?AnomalyObservation
    {
        $contact = $device->getLastContactAt();

        if (!$device->isActive() || !$contact instanceof \DateTimeImmutable) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $device->getRoom(), $device);
        $minutes = ($input->moment->getTimestamp() - $contact->getTimestamp()) / 60;

        if ($minutes < $threshold || !$input->policy->allows($this->kind(), $device->getRoom(), $device)) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $contact,
            [
                '%device%' => $device->getName(),
                '%minutes%' => (string) (int) round($minutes),
                '%threshold%' => (string) (int) round($threshold),
            ],
            $device->getRoom(),
            $device,
        );
    }
}
