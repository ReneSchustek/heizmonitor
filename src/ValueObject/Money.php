<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Geldbetrag — als Zeichenkette gerechnet, niemals als Gleitkommazahl.
 *
 * `0.1 + 0.2` ist in Gleitkomma nicht `0.3`. Bei einer Temperatur fällt das niemandem
 * auf; bei einer Abrechnung über zwölf Monatsabschläge summiert es sich zu Cents, die
 * niemand erklären kann — und eine Abrechnung, deren Summe um zwei Cent danebenliegt, ist
 * wertlos. Gerechnet wird deshalb mit `bcmath` auf zwei Nachkommastellen, und der Wert
 * verlässt diese Klasse nur als Zeichenkette.
 *
 * Zwei Währungen werden nicht addiert. Es gibt keinen Kurs in dieser Anwendung, und
 * einen zu erfinden wäre schlimmer, als die Rechnung abzulehnen.
 *
 * Gerundet wird beim Anlegen, nicht beim Rechnen. Ein Betrag mit drei Nachkommastellen
 * ist kein Geldbetrag; er wird kaufmännisch auf zwei gelegt und ist von da an genau.
 */
final readonly class Money
{
    /** Zwei Nachkommastellen — mehr hat kein Betrag auf einer Rechnung. */
    public const int SCALE = 2;

    /**
     * @param numeric-string $amount
     */
    private function __construct(
        public string $amount,
        public string $currency,
    ) {
    }

    /**
     * @throws \InvalidArgumentException wenn der Betrag keine Zahl ist — ein unlesbarer
     *                                   Betrag ist ein Programmfehler, kein Nullwert
     */
    public static function of(string $amount, string $currency): self
    {
        $trimmed = str_replace(',', '.', trim($amount));

        if (!is_numeric($trimmed)) {
            throw new \InvalidArgumentException(\sprintf('"%s" ist kein Betrag.', $amount));
        }

        return new self(self::round($trimmed), $currency);
    }

    public static function zero(string $currency): self
    {
        return new self(bcadd('0', '0', self::SCALE), $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcadd($this->amount, $other->amount, self::SCALE), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(bcsub($this->amount, $other->amount, self::SCALE), $this->currency);
    }

    /**
     * Vervielfacht den Betrag — etwa zwölf Monatsabschläge zu einer Jahressumme.
     */
    public function times(int $factor): self
    {
        return new self(bcmul($this->amount, (string) $factor, self::SCALE), $this->currency);
    }

    /**
     * Der Betrag im Verhältnis zweier ganzer Zahlen.
     *
     * Zwei ganze Zahlen und kein Faktor als Gleitkommazahl. Ein Verhältnis wie 1,07 ist
     * schon gerundet, bevor es den Betrag berührt; bei einer Jahresabrechnung steht am Ende
     * eine Summe, die sich von der handschriftlich nachgerechneten unterscheidet.
     *
     * @param positive-int $numerator
     * @param positive-int $denominator
     */
    public function inRatio(int $numerator, int $denominator): self
    {
        // Zwei Stellen mehr als der Betrag: Gerundet wird erst das Ergebnis, nicht die Zwischenstufe.
        return new self(
            self::round(bcdiv(bcmul($this->amount, (string) $numerator, self::SCALE + 2), (string) $denominator, self::SCALE + 2)),
            $this->currency,
        );
    }

    public function isZero(): bool
    {
        return 0 === bccomp($this->amount, '0', self::SCALE);
    }

    public function isNegative(): bool
    {
        return -1 === bccomp($this->amount, '0', self::SCALE);
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return bccomp($this->amount, $other->amount, self::SCALE);
    }

    /**
     * Für die Anzeige — erst hier wird aus dem Betrag eine Zahl.
     *
     * Die Umwandlung ist verlustfrei, solange der Betrag in zwei Nachkommastellen passt;
     * sie steht ausdrücklich an dieser einen Stelle, damit sich niemand darauf verlässt,
     * dass irgendwo sonst gerechnet werden dürfte.
     */
    public function asNumber(): float
    {
        return (float) $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    /**
     * Kaufmännisch auf zwei Stellen — `bcadd` schneidet ab, statt zu runden.
     *
     * @param numeric-string $amount
     *
     * @return numeric-string
     */
    private static function round(string $amount): string
    {
        $offset = str_starts_with($amount, '-') ? '-0.005' : '0.005';

        return bcadd($amount, $offset, self::SCALE);
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new \InvalidArgumentException(\sprintf('Beträge in "%s" und "%s" lassen sich nicht verrechnen.', $this->currency, $other->currency));
        }
    }
}
