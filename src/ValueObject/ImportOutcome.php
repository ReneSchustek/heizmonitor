<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocument;

/**
 * Was aus dem Hochladen einer Abrechnung geworden ist.
 *
 * Entweder liegt ein Dokument vor, oder es gibt einen Grund, warum nicht. Beides zugleich
 * gibt es nicht — ein halb aufgenommenes Dokument wäre ein Beleg, auf den sich niemand
 * berufen kann.
 */
final readonly class ImportOutcome
{
    /**
     * @param array<string, string|int> $parameters was die Meldung an den Benutzer beziffert
     */
    private function __construct(
        public ?BillingDocument $document,
        public ?string $refusal,
        public array $parameters = [],
    ) {
    }

    public static function of(BillingDocument $document): self
    {
        return new self($document, null);
    }

    /**
     * @param array<string, string|int> $parameters
     */
    public static function refused(string $reason, array $parameters = []): self
    {
        return new self(null, $reason, $parameters);
    }

    public function isRefused(): bool
    {
        return null !== $this->refusal;
    }
}
