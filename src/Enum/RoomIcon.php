<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Zeichen, die ein Raum tragen kann.
 *
 * Ein fester Satz, damit die Übersicht ruhig bleibt und niemand ein Zeichen wählt, das auf
 * dem nächsten Betriebssystem als leeres Rechteck erscheint. Das Zeichen ergänzt den Namen
 * und ersetzt ihn nicht — für die Sprachausgabe steht der Name da, nicht das Zeichen.
 */
enum RoomIcon: string
{
    case LivingRoom = 'living_room';
    case Bedroom = 'bedroom';
    case Kitchen = 'kitchen';
    case Bathroom = 'bathroom';
    case Office = 'office';
    case ChildrenRoom = 'children_room';
    case Hallway = 'hallway';
    case Basement = 'basement';
    case Storage = 'storage';
    case Other = 'other';

    public function glyph(): string
    {
        return match ($this) {
            self::LivingRoom => '🛋',
            self::Bedroom => '🛏',
            self::Kitchen => '🍳',
            self::Bathroom => '🛁',
            self::Office => '💻',
            self::ChildrenRoom => '🧸',
            self::Hallway => '🚪',
            self::Basement => '🪜',
            self::Storage => '📦',
            self::Other => '▫',
        };
    }
}
