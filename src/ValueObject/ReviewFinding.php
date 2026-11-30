<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocumentValue;
use App\Enum\FindingSeverity;

/**
 * Was eine Prüfung festgestellt hat.
 *
 * Ein Befund beschreibt, was rechnerisch nicht passt — er schließt nicht auf eine
 * Ursache. „Die Summe der Einzelpositionen weicht um 12,40 € vom ausgewiesenen
 * Gesamtbetrag ab" ist ein Befund. „Die Abrechnung ist falsch" ist eine Bewertung, und die
 * trifft kein Programm.
 *
 * Erwartung, tatsächlicher Wert und Differenz gehören dazu. Ein Befund ohne Zahlen
 * zwingt den Leser, die Rechnung selbst zu suchen — und dann legt er den Bericht weg.
 *
 * Beträge und Mengen bleiben Wertobjekte. Sie in den Text einzusetzen hieße, sie hier zu
 * formatieren; in einer deutschen Oberfläche stünde dann ein englischer Dezimalpunkt. Die
 * Anzeige formatiert sie, so wie sie es überall sonst tut.
 *
 * Die Fundstelle macht ihn nachprüfbar. Ein Beleg, den man nicht aufschlagen kann, ist
 * keiner.
 */
final readonly class ReviewFinding
{
    /**
     * @param string               $rule   der Schlüssel der Prüfung, unveränderlich
     * @param array<string,string> $params Platzhalter des Befundtexts — Anzahlen, Prozente
     *                                     und Namen, nichts, was formatiert werden müsste
     * @param list<string>         $labels Übersetzungsschlüssel der betroffenen Angaben; sie
     *                                     werden aufgezählt und nicht in den Text gesetzt
     * @param ?BillingDocumentValue $source die Stelle im Dokument, sofern es eine gibt
     */
    public function __construct(
        public string $rule,
        public FindingSeverity $severity,
        public ?Money $expected = null,
        public ?Money $actual = null,
        public ?Quantity $expectedQuantity = null,
        public ?Quantity $actualQuantity = null,
        public array $params = [],
        public array $labels = [],
        public ?BillingDocumentValue $source = null,
    ) {
    }

    /**
     * Der Übersetzungsschlüssel des Befundtexts.
     */
    public function message(): string
    {
        return \sprintf('review.finding.%s.%s', $this->rule, $this->severity->value);
    }

    public function label(): string
    {
        return 'review.rule.'.$this->rule;
    }

    public function isFinding(): bool
    {
        return $this->severity->isFinding();
    }

    /**
     * Der Abstand zwischen tatsächlichem Wert und Erwartung.
     */
    public function difference(): ?Money
    {
        return $this->expected instanceof Money && $this->actual instanceof Money
            ? $this->actual->minus($this->expected)
            : null;
    }

    public function quantityDifference(): ?Quantity
    {
        return $this->expectedQuantity instanceof Quantity && $this->actualQuantity instanceof Quantity
            ? $this->actualQuantity->minus($this->expectedQuantity)
            : null;
    }
}
