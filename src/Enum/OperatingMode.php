<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Betriebsart eines Geräts.
 *
 * Sie steht als Kennzahl in der Messwerttabelle. Bei Millionen Zeilen kostet eine
 * zusätzliche Textspalte echten Platz, und sie bliebe für alle anderen Metriken leer. Die
 * Kennzahl ist keine erfundene Größe, sondern eine Verschlüsselung: Was die
 * Anlage nennt, steht hier, und was sie sonst nennt, wird nicht aufgezeichnet — statt es
 * auf eine bekannte Art zu runden.
 */
enum OperatingMode: string
{
    case Automatic = 'auto';
    case Manual = 'manual';
    case Holiday = 'holiday';
    case Boost = 'boost';
    case Off = 'off';

    /**
     * Die Kennzahl, unter der die Betriebsart in einer Zeitreihe steht.
     */
    public function code(): int
    {
        return match ($this) {
            self::Automatic => 0,
            self::Manual => 1,
            self::Holiday => 2,
            self::Boost => 3,
            self::Off => 4,
        };
    }

    public static function fromCode(int $code): ?self
    {
        foreach (self::cases() as $mode) {
            if ($mode->code() === $code) {
                return $mode;
            }
        }

        return null;
    }

    public function label(): string
    {
        return 'mode.'.$this->value;
    }
}
