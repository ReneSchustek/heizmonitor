<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Das Ergebnis eines Verbindungstests.
 *
 * Es wird berichtet und nicht geworfen: In der Oberfläche soll stehen, was nicht ging, und
 * eine Ausnahme ist dafür das falsche Mittel.
 *
 * Die Meldung enthält keine Zugangsdaten. Sie wird angezeigt und protokolliert.
 */
final readonly class ConnectionCheck
{
    /**
     * @param list<string> $notes     was auf dem Weg auffiel — erreichbare Fassung,
     *                                fehlende Berechtigung, veraltete Firmware
     * @param bool         $retryable ob ein zweiter Versuch überhaupt Aussicht hat. Ein
     *                                abgelehntes Kennwort wird beim zweiten Mal nicht
     *                                richtig; eine Zeitüberschreitung schon
     */
    public function __construct(
        public bool $successful,
        public string $message,
        public \DateTimeImmutable $checkedAt,
        public array $notes = [],
        public bool $retryable = false,
    ) {
    }
}
