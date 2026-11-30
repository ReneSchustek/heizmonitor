<?php

declare(strict_types=1);

namespace App\Port\Exception;

/**
 * Ein Fehler beim Sprechen mit der Außenwelt.
 *
 * Die tragende Unterscheidung ist `isRetryable()`. Eine Zeitüberschreitung lohnt einen
 * zweiten Versuch, ein falsches Kennwort nicht — und beim zwanzigsten Versuch sperrt die
 * Gegenstelle das Konto. Wer beides gleich behandelt, baut entweder eine Anwendung, die
 * bei jedem Netzhusten aufgibt, oder eine, die sich selbst aussperrt.
 *
 * Im Kontext stehen keine Zugangsdaten. Er landet im Protokoll, und ein Protokoll mit
 * Kennwörtern ist ein zweiter Ort, an dem sie stehen.
 */
abstract class IntegrationException extends \RuntimeException
{
    /**
     * @param array<string, string|int|bool|null> $context was für die Fehlersuche gebraucht
     *                                                     wird — Gastgeber, Gerät, Dauer
     */
    public function __construct(
        string $message,
        private readonly array $context = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Ob ein erneuter Versuch Aussicht auf Erfolg hat.
     */
    abstract public function isRetryable(): bool;

    /**
     * @return array<string, string|int|bool|null>
     */
    public function context(): array
    {
        return $this->context;
    }
}
