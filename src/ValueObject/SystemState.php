<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeConnection;

/**
 * Wie es um die Anlage steht.
 *
 * Der wichtigste Fall ist der stille. Steht die Abfrage, sehen alle Kacheln weiter
 * plausibel aus — sie zeigen eben die letzten Werte. Erst diese Zeile sagt, dass die
 * letzten Werte von gestern sind.
 */
final readonly class SystemState
{
    /**
     * @param list<SmartHomeConnection> $broken   Verbindungen im Fehlerzustand
     * @param list<BatteryWarning>      $batteries Geräte unter der eingestellten Schwelle
     */
    public function __construct(
        public int $rooms,
        public int $devices,
        public ?\DateTimeImmutable $lastSuccess = null,
        public bool $overdue = false,
        public array $broken = [],
        public array $batteries = [],
    ) {
    }

    /**
     * Ob überhaupt eine Verbindung eingerichtet ist. Ohne sie ist nichts gestört — es ist
     * nur noch nichts angeschlossen.
     */
    public function isSetUp(): bool
    {
        return $this->devices > 0;
    }

    public function isTroubled(): bool
    {
        return $this->overdue || [] !== $this->broken;
    }
}
