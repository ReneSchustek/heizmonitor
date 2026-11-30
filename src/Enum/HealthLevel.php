<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie es um die Anlage insgesamt steht, in einem Wort.
 *
 * Die Stufen entsprechen den Farben der Hinweise: Der Wert ist zugleich die Endung der Klasse
 * in der Oberfläche.
 */
enum HealthLevel: string
{
    case Fine = 'success';
    case Notice = 'warn';
    case Fault = 'error';

    public function label(): string
    {
        return 'dashboard.overview.level.'.strtolower($this->name);
    }
}
