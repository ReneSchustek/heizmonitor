<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\DeviceType;
use App\Port\Dto\DeviceCandidate;

/**
 * Ein gefundenes Gerät, wie es zur Auswahl steht.
 *
 * Es trägt zusammen, was die Oberfläche für eine Entscheidung braucht: was die Anlage
 * meldet, was die Anwendung daraus macht, und ob das Gerät schon übernommen ist.
 *
 * Übernommene Geräte verschwinden nicht aus der Liste. Wer sucht, will sehen, was da
 * ist — nicht nur, was noch fehlt. Auswählbar sind sie deshalb trotzdem nicht.
 */
final readonly class DeviceOffer
{
    public function __construct(
        public DeviceCandidate $candidate,
        public DeviceType $type,
        public ?SmartHomeDevice $adopted = null,
    ) {
    }

    public function isAdopted(): bool
    {
        return null !== $this->adopted;
    }

    /**
     * Ob die Anwendung mit dem Gerät überhaupt etwas anfangen kann. Angeboten wird es auch
     * dann, wenn nicht — mit dem Hinweis, dass nichts davon zu erwarten ist.
     */
    public function isUsable(): bool
    {
        return [] !== $this->candidate->capabilities;
    }
}
