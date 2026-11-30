<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Billing;

use App\Enum\BillingField;
use App\Enum\DocumentTextOrigin;
use App\Integration\Billing\Dew21DocumentParser;
use App\Port\Dto\ParsedValue;
use App\Service\GermanNotation;
use App\Tests\Support\SampleBilling;
use App\ValueObject\DocumentPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Jahresrechnung des Wärme- und Wasserlieferanten.
 *
 * Sie ist keine Heizkostenabrechnung. Der Lieferant rechnet ab, was das Haus bezogen
 * hat; der Abrechner verteilt dieselben Kosten auf die Wohnungen. Beide liegen im selben
 * Umschlag, und beide nennen eine „Gesamtforderung" — die eine die des Hauses, die andere
 * die eigene.
 *
 * Die tragende Prüfung ist die Unterscheidung der beiden Beträge einer Zeile. Links
 * steht der Bezug der Liegenschaft, rechts der eigene Anteil; sie unterscheiden sich um etwa
 * das Hundertfache.
 */
#[CoversClass(Dew21DocumentParser::class)]
final class Dew21DocumentParserTest extends TestCase
{
    public function testThePeriodAndTheOwnShareAreRead(): void
    {
        $values = $this->parse(SampleBilling::supplierInvoice());

        self::assertSame('2024-12-01', $this->valueOf($values, BillingField::PeriodStart));
        self::assertSame('2025-11-30', $this->valueOf($values, BillingField::PeriodEnd));
        self::assertSame('650.00', $this->valueOf($values, BillingField::TotalCosts));
        self::assertSame('400.00', $this->valueOf($values, BillingField::AdvancePayments));
        self::assertSame('250.00', $this->valueOf($values, BillingField::AdditionalPayment));
    }

    public function testTheCostsOfThePropertyAreNotTheOwnShare(): void
    {
        // Beide Zahlen stehen in derselben Zeile. Wer 40.000,00 für den eigenen Anteil
        // hält, hat sich um etwa das Hundertfache vertan.
        $values = $this->parse(SampleBilling::supplierInvoice());

        self::assertSame('40000.00', $this->valueOf($values, BillingField::PropertyHeatingCosts));
        self::assertSame('10000.00', $this->valueOf($values, BillingField::PropertyWaterCosts));
        self::assertNotSame(
            $this->valueOf($values, BillingField::PropertyHeatingCosts),
            $this->valueOf($values, BillingField::TotalCosts),
        );
    }

    public function testAMinusBelongsToTheViewAndNotToTheAmount(): void
    {
        // „Abschlagszahlungen -400,00 EUR" ist eine geleistete Zahlung von 400 Euro.
        $values = $this->parse(SampleBilling::supplierInvoice());

        self::assertSame('400.00', $this->valueOf($values, BillingField::AdvancePayments));

        $credit = $this->parse(SampleBilling::supplierCredit());
        self::assertSame('300.00', $this->valueOf($credit, BillingField::Credit));
    }

    public function testAHeatingCostStatementIsNotItsBusiness(): void
    {
        // Der Abrechner hat seinen eigenen Auswerter. Zwei, die sich für dasselbe
        // Dokument zuständig erklären, liefern zwei Sätze erkannter Werte.
        self::assertFalse($this->parser()->supports($this->pagesOf(SampleBilling::firstYear())));
        self::assertFalse($this->parser()->supports($this->pagesOf(SampleBilling::printedForm())));
        self::assertTrue($this->parser()->supports($this->pagesOf(SampleBilling::supplierInvoice())));
    }

    public function testEveryValueCarriesPageAndExcerpt(): void
    {
        foreach ($this->parse(SampleBilling::supplierInvoice()) as $value) {
            self::assertNotNull($value->page, $value->key.' trägt keine Seite.');
            self::assertNotNull($value->line, $value->key.' trägt keine Zeile.');
            self::assertNotSame('', (string) $value->excerpt, $value->key.' trägt keinen Rohtext.');
        }
    }

    public function testTheParserNamesItselfAndItsLimit(): void
    {
        self::assertSame('DEW21', $this->parser()->name());
        self::assertSame(30, $this->parser()->timeout());
    }

    /**
     * @param list<list<string>> $pages
     *
     * @return list<ParsedValue>
     */
    private function parse(array $pages): array
    {
        return $this->parser()->parse($this->pagesOf($pages));
    }

    /**
     * @param list<list<string>> $pages
     *
     * @return list<DocumentPage>
     */
    private function pagesOf(array $pages): array
    {
        $read = [];
        $number = 0;

        foreach ($pages as $lines) {
            $read[] = new DocumentPage(++$number, 'rechnung.pdf', implode("\n", $lines), DocumentTextOrigin::Read);
        }

        return $read;
    }

    /**
     * @param list<ParsedValue> $values
     */
    private function valueOf(array $values, BillingField $field): ?string
    {
        foreach ($values as $value) {
            if ($value->key === $field->value) {
                return $value->value;
            }
        }

        return null;
    }

    private function parser(): Dew21DocumentParser
    {
        return new Dew21DocumentParser(new GermanNotation(), 30);
    }
}
