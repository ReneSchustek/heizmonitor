<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Billing;

use App\Enum\BillingField;
use App\Enum\DocumentTextOrigin;
use App\Integration\Billing\TechemDocumentParser;
use App\Port\Dto\ParsedValue;
use App\Service\GermanNotation;
use App\Tests\Support\SampleBilling;
use App\ValueObject\DocumentPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Auswerter — ohne Datenbank, ohne Oberfläche: Seitentext hinein, erkannte Werte heraus.
 *
 * Zwei Jahrgänge. Der eine schreibt „Abrechnungszeitraum", der andere
 * „Nutzungszeitraum"; der eine „Gesamtkosten", der andere „Gesamtbetrag". Ein Auswerter,
 * der nur einen davon kennt, fällt beim nächsten Formularwechsel aus.
 *
 * Jeder Wert trägt seine Fundstelle. Ein Wert ohne Seite wäre ein Beleg, den niemand
 * gegen das Original halten kann — deshalb wird die Seite hier für jeden Fund geprüft und
 * nicht nur für einen.
 */
#[CoversClass(TechemDocumentParser::class)]
final class TechemDocumentParserTest extends TestCase
{
    public function testTheOlderYearIsRead(): void
    {
        $values = $this->parse(SampleBilling::firstYear());

        self::assertSame('2024-12-01', $this->valueOf($values, BillingField::PeriodStart));
        self::assertSame('2025-11-30', $this->valueOf($values, BillingField::PeriodEnd));
        self::assertSame('412.55', $this->valueOf($values, BillingField::BaseCosts));
        self::assertSame('688.20', $this->valueOf($values, BillingField::ConsumptionCosts));
        self::assertSame('1100.75', $this->valueOf($values, BillingField::TotalCosts));
        self::assertSame('1020.00', $this->valueOf($values, BillingField::AdvancePayments));
        self::assertSame('80.75', $this->valueOf($values, BillingField::AdditionalPayment));
        self::assertSame('42.300', $this->valueOf($values, BillingField::WaterConsumption));
        self::assertSame('2025-11-30', $this->valueOf($values, BillingField::ReferenceDate));
        self::assertSame('118.5', $this->valueOf($values, BillingField::EstimatedValue));
        self::assertSame('LN', $this->valueOf($values, BillingField::LnMarking));
    }

    public function testTheNewerYearIsReadDespiteOtherLabels(): void
    {
        $values = $this->parse(SampleBilling::secondYear());

        self::assertSame('2025-12-01', $this->valueOf($values, BillingField::PeriodStart));
        self::assertSame('2026-11-30', $this->valueOf($values, BillingField::PeriodEnd));
        self::assertSame('398.10', $this->valueOf($values, BillingField::BaseCosts));
        // „Wärmekosten" statt „Verbrauchskosten", „Gesamtbetrag" statt „Gesamtkosten".
        self::assertSame('712.40', $this->valueOf($values, BillingField::ConsumptionCosts));
        self::assertSame('1110.50', $this->valueOf($values, BillingField::TotalCosts));
        self::assertSame('1200.00', $this->valueOf($values, BillingField::AdvancePayments));
        self::assertSame('89.50', $this->valueOf($values, BillingField::Credit));
        self::assertSame('987654321', $this->valueOf($values, BillingField::DeviceNumber));
        self::assertSame('1200', $this->valueOf($values, BillingField::RadiatorOutput));
        self::assertSame('305.5', $this->valueOf($values, BillingField::ConsumptionUnits));
        self::assertSame('70/30', $this->valueOf($values, BillingField::DistributionKey));
    }

    public function testThePrintedFormIsReadAsWell(): void
    {
        // Das Formular, wie es im Briefkasten liegt: Der Zeitraum steht unter seiner
        // Überschrift, und der eigene Anteil heißt „Ihr Anteil an den Gesamtkosten".
        $values = $this->parse(SampleBilling::printedForm());

        self::assertSame('2024-12-01', $this->valueOf($values, BillingField::PeriodStart));
        self::assertSame('2025-11-30', $this->valueOf($values, BillingField::PeriodEnd));
        self::assertSame('650.00', $this->valueOf($values, BillingField::TotalCosts));
        self::assertSame('400.00', $this->valueOf($values, BillingField::AdvancePayments));
    }

    public function testTheCostsOfThePropertyStandBesideTheOwnShare(): void
    {
        // Sie stehen auf derselben Seite und meinen Verschiedenes. Wer „Gesamtkosten
        // Heizungsanlage" für den eigenen Anteil hält, hat sich um das Hundertfache vertan.
        $values = $this->parse(SampleBilling::printedForm());

        self::assertSame('40000.00', $this->valueOf($values, BillingField::PropertyHeatingCosts));
        self::assertSame('10000.00', $this->valueOf($values, BillingField::PropertyWaterCosts));
        self::assertSame('650.00', $this->valueOf($values, BillingField::TotalCosts));
    }

    public function testEveryDeviceOfTheOlderYearIsFound(): void
    {
        $values = $this->parse(SampleBilling::firstYear());

        // Zwei Geräte, zwei Nummern: Nach dem ersten Treffer in einer Zeile abzubrechen
        // ließe das zweite Gerät liegen.
        self::assertSame(
            ['123456789', '123456790'],
            $this->allValuesOf($values, BillingField::DeviceNumber),
        );
        self::assertSame(['412.0', '118.5'], $this->allValuesOf($values, BillingField::ConsumptionUnits));
    }

    public function testEveryValueCarriesPageAndExcerpt(): void
    {
        foreach ($this->parse(SampleBilling::firstYear()) as $value) {
            self::assertNotNull($value->page, $value->key.' trägt keine Seite.');
            self::assertGreaterThan(0, $value->page);
            self::assertNotNull($value->line, $value->key.' trägt keine Zeile.');
            self::assertNotSame('', (string) $value->excerpt, $value->key.' trägt keinen Rohtext.');
        }
    }

    public function testTheCostsAreFoundOnTheirOwnPage(): void
    {
        $values = $this->parse(SampleBilling::firstYear());

        self::assertSame(1, $this->pageOf($values, BillingField::PeriodStart));
        self::assertSame(2, $this->pageOf($values, BillingField::WaterConsumption));
        self::assertSame(3, $this->pageOf($values, BillingField::TotalCosts));
    }

    public function testAForeignDocumentIsNotSupported(): void
    {
        self::assertFalse($this->parser()->supports($this->pagesOf(SampleBilling::foreign())));
    }

    public function testTheOwnDocumentsAreSupported(): void
    {
        self::assertTrue($this->parser()->supports($this->pagesOf(SampleBilling::firstYear())));
        self::assertTrue($this->parser()->supports($this->pagesOf(SampleBilling::secondYear())));
    }

    public function testAValueFromARecognisedPageSaysSo(): void
    {
        // Erkannt ist nicht gelesen. Steht das nicht am Wert, hält ein Prüfer eine
        // Vermutung für eine Ablesung — und ein Zahlendreher wandert in die Verteilung.
        $pages = [new DocumentPage(1, 'seite-1.jpg', "Techem Heizkostenabrechnung\nGesamtkosten: 1.100,75 EUR", DocumentTextOrigin::Recognised)];

        foreach ($this->parser()->parse($pages) as $value) {
            self::assertSame(DocumentTextOrigin::Recognised, $value->origin);
            self::assertSame('seite-1.jpg', $value->file);
        }
    }

    public function testADocumentWithoutTheKnownLabelsYieldsNothing(): void
    {
        // Nichts erkannt ist eine Auskunft. Etwas zu erfinden wäre eine Behauptung.
        self::assertSame([], $this->parse([['Techem', 'Abrechnungszeitraum steht hier nicht.']]));
    }

    public function testTheParserNamesItselfAndItsLimit(): void
    {
        self::assertSame('Techem', $this->parser()->name());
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
     * Die Seiten eines nachgebauten Jahrgangs als Text — so, wie eine Textquelle sie
     * liefert.
     *
     * @param list<list<string>> $pages
     *
     * @return list<DocumentPage>
     */
    private function pagesOf(array $pages): array
    {
        $read = [];
        $number = 0;

        foreach ($pages as $lines) {
            $read[] = new DocumentPage(++$number, 'abrechnung.pdf', implode("\n", $lines), DocumentTextOrigin::Read);
        }

        return $read;
    }

    /**
     * @param list<ParsedValue> $values
     */
    private function valueOf(array $values, BillingField $field): ?string
    {
        return $this->allValuesOf($values, $field)[0] ?? null;
    }

    /**
     * @param list<ParsedValue> $values
     *
     * @return list<string>
     */
    private function allValuesOf(array $values, BillingField $field): array
    {
        $found = [];

        foreach ($values as $value) {
            if ($value->key === $field->value) {
                $found[] = $value->value;
            }
        }

        return $found;
    }

    /**
     * @param list<ParsedValue> $values
     */
    private function pageOf(array $values, BillingField $field): ?int
    {
        foreach ($values as $value) {
            if ($value->key === $field->value) {
                return $value->page;
            }
        }

        return null;
    }

    private function parser(): TechemDocumentParser
    {
        return new TechemDocumentParser(new GermanNotation(), 30);
    }
}
