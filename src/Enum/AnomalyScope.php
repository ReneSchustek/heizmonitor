<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Woran eine Auffälligkeit hängt.
 *
 * Der Geltungsbereich entscheidet, was daneben steht. „Batterie unter der Schwelle" ohne
 * Gerätenamen ist keine Auskunft, und „Verbrauchsänderung" ohne Raum auch nicht.
 */
enum AnomalyScope: string
{
    case Property = 'property';
    case Room = 'room';
    case Device = 'device';

    public function label(): string
    {
        return 'anomaly.scope.'.$this->value;
    }
}
