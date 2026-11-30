<?php

declare(strict_types=1);

namespace App\Service\Anomaly;

use App\Entity\SmartHomeDevice;
use App\Enum\AnomalyKind;
use App\Enum\Capability;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;

/**
 * Ein Gerät, dessen Batterie die Schwelle erreicht oder unterschritten hat.
 *
 * Der Hinweis, der Arbeit erspart. Ein leeres Thermostat regelt nicht mehr und meldet
 * nichts; wer erst beim Ausfall davon erfährt, hat die Messreihe schon verloren.
 *
 * Nur bei Geräten, die den Ladestand melden. Ein Gerät ohne diese Fähigkeit hat keinen
 * niedrigen Ladestand — es hat gar keinen.
 */
final readonly class BatteryLowDetector implements AnomalyDetector
{
    public function kind(): AnomalyKind
    {
        return AnomalyKind::BatteryLow;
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
        $battery = $device->getBattery();

        if (!$device->isActive() || null === $battery || !$device->can(Capability::BatteryRead)) {
            return null;
        }

        $threshold = $input->policy->thresholdFor($this->kind(), $device->getRoom(), $device);

        if ($battery > $threshold || !$input->policy->allows($this->kind(), $device->getRoom(), $device)) {
            return null;
        }

        return new AnomalyObservation(
            $this->kind(),
            $input->moment,
            [
                '%device%' => $device->getName(),
                '%battery%' => (string) $battery,
                '%threshold%' => (string) (int) round($threshold),
            ],
            $device->getRoom(),
            $device,
        );
    }
}
