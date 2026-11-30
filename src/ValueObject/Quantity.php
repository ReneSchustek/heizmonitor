<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Eine Verbrauchsmenge — als Zeichenkette gerechnet, niemals als Gleitkommazahl.
 *
 * Dieselbe Falle wie beim Geld. Acht Heizkostenverteiler einer Wohnung werden über drei
 * Perioden summiert; in Gleitkomma steht am Ende eine Zahl, die sich von der handschriftlich
 * nachgerechneten unterscheidet. Eine Verbrauchssumme, die niemand nachrechnen kann, hilft
 * beim Prüfen einer Abrechnung nicht.
 *
 * Zwei Einheiten werden nicht addiert. Verbrauchseinheiten eines Heizkostenverteilers,
 * Kubikmeter und Kilowattstunden sind drei verschiedene Größen. Es gibt keinen
 * Umrechnungsfaktor in dieser Anwendung, und einen zu erfinden wäre schlimmer, als die
 * Rechnung abzulehnen.
 *
 * Die Einheit darf fehlen. Der Zählwert eines Heizkostenverteilers ist dimensionslos;
 * ihm eine Einheit anzuhängen behauptete eine physikalische Menge, die er nicht ist.
 */
final readonly class Quantity
{
    /**
     * Drei Nachkommastellen — ein Wasserzähler weist Liter als Tausendstel Kubikmeter aus,
     * genauer wird keine Abrechnung.
     */
    public const int SCALE = 3;

    /**
     * @param numeric-string $amount
     */
    private function __construct(
        public string $amount,
        public ?string $unit = null,
    ) {
    }

    /**
     * @throws \InvalidArgumentException wenn die Menge keine Zahl ist — ein unlesbarer
     *                                   Zählwert ist ein Programmfehler, kein Nullwert
     */
    public static function of(string $amount, ?string $unit = null): self
    {
        $trimmed = str_replace(',', '.', trim($amount));

        if (!is_numeric($trimmed)) {
            throw new \InvalidArgumentException(\sprintf('"%s" ist keine Menge.', $amount));
        }

        return new self(self::round($trimmed), $unit);
    }

    public static function zero(?string $unit = null): self
    {
        return new self(bcadd('0', '0', self::SCALE), $unit);
    }

    /**
     * @throws \InvalidArgumentException wenn die Einheiten nicht zusammenpassen
     */
    public function plus(self $other): self
    {
        $this->assertSameUnit($other);

        return new self(bcadd($this->amount, $other->amount, self::SCALE), $this->unit);
    }

    /**
     * @throws \InvalidArgumentException wenn die Einheiten nicht zusammenpassen
     */
    public function minus(self $other): self
    {
        $this->assertSameUnit($other);

        return new self(bcsub($this->amount, $other->amount, self::SCALE), $this->unit);
    }

    /**
     * Die Menge, umgerechnet von einer Dauer auf eine andere.
     *
     * Für den Vergleich ungleich langer Perioden — und nur dafür. 313 Einheiten in elf
     * Monaten gegen 643 in zwölf ist kein Vergleich; auf dieselbe Dauer gerechnet schon.
     * Das Ergebnis steht in der Oberfläche als zweite Spalte neben dem Rohwert und
     * ersetzt ihn nicht: Wer eine Abrechnung anficht, argumentiert mit dem abgerechneten
     * Wert.
     *
     * @param positive-int $days     die Dauer, über die diese Menge angefallen ist
     * @param positive-int $referenceDays die Dauer, auf die gerechnet wird
     */
    public function scaledTo(int $days, int $referenceDays): self
    {
        // Zwei Stellen mehr als die Menge: Gerundet wird erst das Ergebnis, nicht die Zwischenstufe.
        return new self(
            self::round(bcdiv(bcmul($this->amount, (string) $referenceDays, self::SCALE + 2), (string) $days, self::SCALE + 2)),
            $this->unit,
        );
    }

    /**
     * Das Mittel über mehrere Mengen derselben Einheit.
     *
     * Eine leere Liste hat kein Mittel. Null zurückzugeben behauptete einen Verbrauch
     * von null, wo gar nichts gemessen wurde.
     *
     * So genau wie seine Eingangswerte und keine Stelle genauer. Ein Mittel aus 420 und
     * 190 ist 305 und nicht 305,000; eines aus 260,1 · 262,2 · 257,8 ist 260,0 und nicht
     * 260,033. Die zusätzlichen Stellen stammen aus der Division und nicht aus einer
     * Ablesung — sie behaupten eine Genauigkeit, die kein Gerät geliefert hat.
     *
     * @param list<self> $quantities
     *
     * @throws \InvalidArgumentException wenn die Einheiten nicht zusammenpassen
     */
    public static function average(array $quantities): ?self
    {
        if ([] === $quantities) {
            return null;
        }

        $sum = self::zero($quantities[0]->unit);
        $decimals = 0;

        foreach ($quantities as $quantity) {
            $sum = $sum->plus($quantity);
            $decimals = max($decimals, $quantity->decimals());
        }

        return new self(
            self::round(self::roundTo(bcdiv($sum->amount, (string) \count($quantities), $decimals + 1), $decimals)),
            $sum->unit,
        );
    }

    /**
     * Wie viele Nachkommastellen diese Menge trägt — bedeutungslose Nullen zählen nicht.
     */
    private function decimals(): int
    {
        $trimmed = $this->trimmed();
        $point = strpos($trimmed, '.');

        return false === $point ? 0 : \strlen($trimmed) - $point - 1;
    }

    public function isZero(): bool
    {
        return 0 === bccomp($this->amount, '0', self::SCALE);
    }

    public function isNegative(): bool
    {
        return -1 === bccomp($this->amount, '0', self::SCALE);
    }

    /**
     * @throws \InvalidArgumentException wenn die Einheiten nicht zusammenpassen
     */
    public function compareTo(self $other): int
    {
        $this->assertSameUnit($other);

        return bccomp($this->amount, $other->amount, self::SCALE);
    }

    /**
     * Die Menge als Zahl — ausschließlich für die Anzeige und für Diagramme.
     *
     * Wer damit weiterrechnet, hat die Ungenauigkeit wieder eingebaut, gegen die diese
     * Klasse antritt.
     */
    public function asNumber(): float
    {
        return (float) $this->amount;
    }

    /**
     * Die Menge, wie sie dasteht: ohne bedeutungslose Nullen am Ende.
     *
     * Ein Heizkostenverteiler zählt in ganzen Einheiten. „412,000" zu schreiben, wo „412"
     * gemeint ist, behauptet eine Genauigkeit, die das Gerät nicht liefert.
     */
    public function trimmed(): string
    {
        if (!str_contains($this->amount, '.')) {
            return $this->amount;
        }

        return rtrim(rtrim($this->amount, '0'), '.');
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    /**
     * Kaufmännisch auf drei Stellen — `bcadd` schneidet ab, statt zu runden.
     *
     * @param numeric-string $amount
     *
     * @return numeric-string
     */
    private static function round(string $amount): string
    {
        return self::roundTo($amount, self::SCALE);
    }

    /**
     * Kaufmännisch auf beliebig viele Stellen.
     *
     * Der Aufschlag ist eine halbe Stelle der Zielgenauigkeit: Bei drei Stellen 0,0005, bei
     * keiner 0,5. Ohne ihn schnitte `bcadd` ab, und 100,5 würde zu 100.
     *
     * @param numeric-string $amount
     *
     * @return numeric-string
     */
    private static function roundTo(string $amount, int $decimals): string
    {
        $half = bcdiv(str_starts_with($amount, '-') ? '-5' : '5', bcpow('10', (string) ($decimals + 1)), $decimals + 1);

        return bcadd($amount, $half, $decimals);
    }

    private function assertSameUnit(self $other): void
    {
        if ($this->unit !== $other->unit) {
            throw new \InvalidArgumentException(\sprintf('Mengen in "%s" und "%s" lassen sich nicht verrechnen.', $this->unit ?? '—', $other->unit ?? '—'));
        }
    }
}
