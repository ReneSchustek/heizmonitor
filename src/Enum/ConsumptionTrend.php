<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wohin sich der Verbrauch eines Raums über die Perioden bewegt.
 *
 * Eine Richtung, keine Vorhersage. Der Trend sagt, wie die letzte Periode zur ersten
 * steht — nicht, was die nächste bringt. Eine Hochrechnung ist etwas anderes und wird als
 * solche gekennzeichnet.
 *
 * Ohne zwei Werte gibt es keine Richtung. Ein Raum mit einer einzigen Ablesung hat
 * keinen Trend, und „gleichbleibend" wäre dort eine Behauptung.
 */
enum ConsumptionTrend: string
{
    case Rising = 'rising';
    case Falling = 'falling';
    case Steady = 'steady';
    case Unknown = 'unknown';

    public function label(): string
    {
        return 'consumption.trend.'.$this->value;
    }

    /**
     * Das Zeichen für die Richtung — es steht neben dem Wort und nicht an seiner Stelle.
     * Ein Pfeil allein ist für eine Sprachausgabe keine Auskunft.
     */
    public function glyph(): string
    {
        return match ($this) {
            self::Rising => '↑',
            self::Falling => '↓',
            self::Steady => '→',
            self::Unknown => '·',
        };
    }
}
