<?php

declare(strict_types=1);

namespace App\Port\Dto;

use App\Enum\Capability;
use App\ValueObject\TemperatureRange;

/**
 * Ein gefundenes Gerät, das noch nicht übernommen ist.
 *
 * Unbekannte Fähigkeiten werden mitgeführt, nicht verworfen. Ein Gerätemodell, das
 * etwas Neues meldet, darf keinen Programmierschritt erzwingen: Es wird übernommen, und
 * was die Anwendung nicht kennt, steht in der Oberfläche als nicht unterstützt.
 */
final readonly class DeviceCandidate
{
    /**
     * @param list<Capability> $capabilities was das Gerät meldet und die Anwendung kennt
     * @param list<string>     $unknown      was es meldet und die Anwendung nicht kennt
     * @param string|null      $firmware     die Fassung des Geräts, sofern die Anlage sie
     *                                       nennt — sie erklärt später, warum ein Gerät auf
     *                                       einmal mehr oder weniger kann
     * @param TemperatureRange|null $targetRange in welchem Bereich und in welchen Schritten
     *                                       sich die Solltemperatur verstellen lässt. Ohne
     *                                       diese Angabe wird kein Wert geprüft — und dann
     *                                       auch keiner gesetzt
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $model,
        public string $manufacturer,
        public array $capabilities,
        public array $unknown = [],
        public ?string $firmware = null,
        public ?string $roomHint = null,
        public ?TemperatureRange $targetRange = null,
    ) {
    }
}
