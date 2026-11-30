<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Was ein Versandlauf getan hat.
 *
 * Teilfehler werden als Teilfehler gemeldet. „4 erfolgreich, 1 fehlgeschlagen" ist eine
 * Auskunft; eine pauschale Erfolgsmeldung über denselben Lauf ist eine Unwahrheit.
 */
final readonly class DispatchResult
{
    public function __construct(
        public int $sent,
        public int $failed,
    ) {
    }

    public function total(): int
    {
        return $this->sent + $this->failed;
    }

    public function isComplete(): bool
    {
        return 0 === $this->failed;
    }
}
