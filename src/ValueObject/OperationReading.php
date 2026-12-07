<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\FindingSeverity;

/**
 * Was eine Betriebsprüfung gefunden hat.
 *
 * Eine Zahl und nicht nur eine Ampel. „Warteschlange: rot" sagt niemandem, ob dort drei
 * Nachrichten liegen oder dreitausend — und ob es besser oder schlechter wird. Die Farbe
 * ordnet ein, die Zahl ist die Auskunft.
 *
 * Der Text steht als Übersetzungsschlüssel. Was hier entsteht, erscheint in der
 * Oberfläche, an der Konsole und in einer Überwachung; ausformuliert stünde es dreimal
 * verschieden da.
 */
final readonly class OperationReading
{
    /**
     * @param string                                   $key      Übersetzungsschlüssel-Stamm des Bereichs
     * @param string                                   $headline die Zahl, um die es geht — schon lesbar
     * @param array<string, string|\DateTimeImmutable> $details  Übersetzungsschlüssel => Wert; Zeitpunkte
     *                                                           formatiert erst die Ausgabe
     * @param ?string                                  $note     Übersetzungsschlüssel des Hinweises
     */
    public function __construct(
        public string $key,
        public FindingSeverity $severity,
        public string $headline,
        public array $details = [],
        public ?string $note = null,
    ) {
    }

    public function label(): string
    {
        return 'operations.'.$this->key.'.title';
    }

    /**
     * Ob dieser Bereich Aufmerksamkeit braucht.
     */
    public function needsAttention(): bool
    {
        return \in_array($this->severity, [FindingSeverity::Remarkable, FindingSeverity::Critical], true);
    }

    /**
     * Die Auskunft als einfache Struktur — für `--json` und für eine Überwachung.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'severity' => $this->severity->value,
            'value' => $this->headline,
            'details' => array_map(
                static fn (string|\DateTimeImmutable $value): string => \is_string($value) ? $value : $value->format(\DATE_ATOM),
                $this->details,
            ),
            'note' => $this->note,
        ];
    }
}
