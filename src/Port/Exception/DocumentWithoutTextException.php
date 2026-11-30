<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Das Dokument ließ sich öffnen, trägt aber keinen Text — ein Scan ohne Texterkennung.
 *
 * Ein eigener Grund, weil er einen eigenen Weg hat. „Unlesbar" schickt den Benutzer zur
 * Datei, „fremder Absender" zum Abrechner; hier hilft beides nicht. Was hilft, ist die
 * Vorlage noch einmal mit Texterkennung auszugeben.
 *
 * Nicht wiederholbar. Derselbe Scan liefert beim zweiten Versuch denselben leeren Text.
 */
final class DocumentWithoutTextException extends IntegrationException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
