<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die beiden Rollen der Anwendung.
 *
 * Der hinterlegte Wert ist der kurze Name für die Konsole; `role()` liefert den Namen, den
 * Symfony erwartet. Ohne diese Trennung stünde in jedem Konsolenaufruf `ROLE_ADMIN`, und
 * ein Tippfehler darin fiele erst beim Anmelden auf.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Viewer = 'viewer';

    public function role(): string
    {
        return match ($this) {
            self::Admin => 'ROLE_ADMIN',
            self::Viewer => 'ROLE_VIEWER',
        };
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
