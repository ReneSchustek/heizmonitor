<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeDevice;
use App\Enum\Capability;
use App\Port\Dto\DeviceReading;
use App\Port\Exception\IntegrationException;

/**
 * Die Sollwerte, die gerade wirklich an den Geräten stehen.
 *
 * Frisch gelesen, nicht aus der Messreihe. Der gespeicherte Wert ist der Stand von
 * vorhin; zwischen ihm und jetzt können ein Zeitplan oder ein Handgriff am Thermostat
 * liegen. Eine Vorschau, die sich darauf stützt, verspricht etwas anderes, als danach
 * geschieht.
 *
 * Eine Abfrage je Verbindung, nicht je Gerät. Die Anlage liefert den ganzen Stand in
 * einer Antwort; zwölf Einzelabfragen wären zwölf Gelegenheiten für einen Teilausfall.
 *
 * Eine nicht erreichbare Anlage liefert keinen Wert — und keine Null. Ihre Geräte
 * fehlen im Ergebnis; wer sie braucht, sagt „nicht lesbar" statt einen alten Wert
 * weiterzurechnen.
 *
 * Gebraucht wird das dreimal: in der Vorschau, in der Rücknahme und im Zeitplanlauf. Drei
 * eigene Schleifen liefen auseinander — eine, die `\Throwable` fängt, verschwiege jeden
 * Programmfehler.
 */
final readonly class CurrentTargets
{
    public function __construct(
        private ProviderRegistry $providers,
    ) {
    }

    /**
     * Die Sollwerte je Gerätekennung. Was fehlt, war nicht zu lesen.
     *
     * @param list<SmartHomeDevice> $devices
     *
     * @return array<int, float>
     */
    public function of(array $devices): array
    {
        $targets = [];

        foreach ($this->byConnection($devices) as $group) {
            foreach ($this->readingsOf($group[0]) as $reading) {
                $value = $reading->values[Capability::TemperatureTarget->value] ?? null;

                if (!is_numeric($value)) {
                    continue;
                }

                foreach ($group as $device) {
                    if ($device->getExternalId() === $reading->externalId) {
                        $targets[(int) $device->getId()] = (float) $value;
                    }
                }
            }
        }

        return $targets;
    }

    /**
     * Der Sollwert eines einzelnen Geräts. `null` heißt: nicht zu lesen.
     */
    public function ofDevice(SmartHomeDevice $device): ?float
    {
        return $this->of([$device])[(int) $device->getId()] ?? null;
    }

    /**
     * @return list<DeviceReading>
     */
    private function readingsOf(SmartHomeDevice $anyOfTheConnection): array
    {
        try {
            return $this->providers->for($anyOfTheConnection->getConnection())->readAll();
        } catch (IntegrationException) {
            // Die ganze Anlage antwortet nicht. Ihre Geräte fehlen im Ergebnis — mit einem
            // alten Wert weiterzurechnen wäre schlimmer.
            return [];
        }
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<non-empty-list<SmartHomeDevice>>
     */
    private function byConnection(array $devices): array
    {
        $groups = [];

        foreach ($devices as $device) {
            $groups[(int) $device->getConnection()->getId()][] = $device;
        }

        return array_values($groups);
    }
}
