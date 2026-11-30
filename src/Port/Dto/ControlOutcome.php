<?php

declare(strict_types=1);

namespace App\Port\Dto;

use App\Enum\Capability;

/**
 * Was aus einem Steuerbefehl geworden ist.
 *
 * Ein Fehlschlag wird als Fehlschlag gemeldet und nicht in einer Sammelmeldung versteckt.
 * Bei fünf Geräten heißt das Ergebnis „vier erfolgreich, eines fehlgeschlagen" — nie
 * „erledigt".
 */
final readonly class ControlOutcome
{
    public function __construct(
        public string $externalId,
        public Capability $capability,
        public bool $successful,
        public \DateTimeImmutable $performedAt,
        public ?string $message = null,
    ) {
    }
}
