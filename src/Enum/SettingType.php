<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Art eines Einstellungswerts.
 *
 * Sie steht in der Beschreibung der Einstellung und nicht am Zugriff: Wer eine Einstellung
 * ausliest, bekommt einen getippten Wert zurück und muss nicht wissen, wie er in der
 * Datenbank steht. Ein gemischter Rückgabetyp verlagerte diese Frage an jede Aufrufstelle.
 */
enum SettingType: string
{
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Duration = 'duration';
    case Decimal = 'decimal';
    case Text = 'text';

    /**
     * Prüft, ob eine abgelegte Zeichenkette zu dieser Art passt.
     *
     * Gespeichert wird jeder Wert als Text — eine Spalte je Art wäre eine Tabelle mit
     * lauter leeren Feldern. Die Prüfung holt nach, was die Spalte nicht leisten kann.
     */
    public function accepts(string $value): bool
    {
        return match ($this) {
            self::Integer => 1 === preg_match('/^-?\d+$/', $value),
            self::Boolean => \in_array($value, ['true', 'false'], true),
            self::Duration => self::isDuration($value),
            self::Decimal => 1 === preg_match('/^-?\d+(\.\d+)?$/', $value),
            self::Text => true,
        };
    }

    private static function isDuration(string $value): bool
    {
        try {
            new \DateInterval($value);

            return true;
        } catch (\DateMalformedIntervalStringException) {
            return false;
        }
    }
}
