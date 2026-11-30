<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie viel eine Sicherung umfasst.
 *
 * Ohne Messwerte ist kein halber Umfang, sondern ein eigener Zweck. Zwölf Millionen
 * Messwerte im Jahr machen aus einer Sicherung vor dem Deployment eine Sache von Minuten;
 * die Struktur, die Abrechnungen und die Einstellungen sind in Sekunden gesichert. Wer die
 * Messreihe braucht, nimmt die vollständige.
 *
 * Die Tabelle bleibt auch ohne ihre Zeilen im Abzug. Sonst fehlte nach dem Einspielen
 * nicht nur der Inhalt, sondern die Tabelle selbst.
 */
enum BackupScope: string
{
    case Full = 'voll';
    case WithoutMeasurements = 'ohne-messwerte';

    public function label(): string
    {
        return 'backup.scope.'.$this->value;
    }

    /**
     * Die Tabellen, deren Zeilen nicht mitgehen.
     *
     * @return list<string>
     */
    public function withoutData(): array
    {
        return self::WithoutMeasurements === $this ? ['public.app_measurement'] : [];
    }
}
