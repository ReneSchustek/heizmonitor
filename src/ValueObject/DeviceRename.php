<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;

/**
 * Ein Gerät, das an der Anlage jetzt anders heißt.
 *
 * Es ist ein Vorschlag und keine Änderung: Der Abgleich entscheidet nicht, wie ein Gerät
 * in der Anwendung heißt — das hat jemand einmal entschieden, und dabei bleibt es, bis er
 * es anders will.
 */
final readonly class DeviceRename
{
    public function __construct(
        public SmartHomeDevice $device,
        public string $providerName,
    ) {
    }
}
