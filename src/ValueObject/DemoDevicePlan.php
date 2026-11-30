<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\Capability;
use App\Enum\DemoDeviceKind;

/**
 * Ein Gerät des Demo-Bestands, bevor es angelegt ist.
 *
 * Die Fähigkeiten stehen je Gerät und nicht je Art. Eine Anlage, in der alle
 * Thermostate dasselbe können, ist keine, die es gibt — und eine Anwendung, die vor jedem
 * Steuerbefehl die Fähigkeit prüft, hat in einem solchen Bestand nichts zu prüfen.
 */
final readonly class DemoDevicePlan
{
    /**
     * @param list<Capability> $capabilities
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $model,
        public DemoDeviceKind $kind,
        public array $capabilities,
        /** Der Raum, in dem das Gerät hängt — als Position in der Raumliste. */
        public int $room,
        /** Die Verbindung, über die es erreicht wird — als Position in der Verbindungsliste. */
        public int $connection = 0,
        /** Ob dieses Gerät eine zeitweise Datenlücke hat. */
        public bool $gap = false,
        /** Ob die Batterie dieses Geräts zur Neige geht. */
        public bool $weakBattery = false,
    ) {
    }

    public function has(Capability $capability): bool
    {
        return \in_array($capability, $this->capabilities, true);
    }
}
