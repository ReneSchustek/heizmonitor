<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, auf Auffälligkeiten zu prüfen.
 *
 * Zwei Takte in einer Nachricht. Ein nicht erreichbares Gerät merkt man in Minuten, eine
 * Verbrauchsänderung im Jahr; der häufige Lauf (`liveOnly`) prüft deshalb nur die Arten,
 * die sich binnen Minuten ändern können, der nächtliche alle.
 */
final readonly class ScanAnomalies
{
    public function __construct(
        public bool $liveOnly = true,
    ) {
    }
}
