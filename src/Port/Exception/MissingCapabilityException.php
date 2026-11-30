<?php

declare(strict_types=1);

namespace App\Port\Exception;

use App\Enum\Capability;

/**
 * Das Gerät kann nicht, was von ihm verlangt wurde.
 *
 * Nicht wiederholbar — und ein Fehler der Anwendung, nicht des Benutzers: Vor jedem
 * Steuerbefehl wird die Fähigkeit geprüft. Kommt diese Ausnahme trotzdem, ist eine Prüfung
 * vergessen worden.
 */
final class MissingCapabilityException extends IntegrationException
{
    public static function for(string $externalId, Capability $capability): self
    {
        return new self(
            \sprintf('Das Gerät "%s" kann "%s" nicht.', $externalId, $capability->value),
            ['device' => $externalId, 'capability' => $capability->value],
        );
    }

    public function isRetryable(): bool
    {
        return false;
    }
}
