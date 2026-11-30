<?php

declare(strict_types=1);

namespace App\Integration\Billing;

use App\Enum\BillingField;
use App\Port\BillingDocumentParserInterface;
use App\Port\Dto\ParsedValue;
use App\Service\GermanNotation;
use App\ValueObject\DocumentPage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Liest die Jahresrechnung eines Wärme- und Wasserlieferanten.
 *
 * Sie ist etwas anderes als eine Heizkostenabrechnung, und beide liegen im selben
 * Umschlag. Der Lieferant rechnet ab, was das Haus bezogen hat, und nennt daneben den
 * eigenen Anteil; der Abrechner verteilt dieselben Kosten auf die Wohnungen. Wer beides in
 * einen Auswerter legt, bekommt Muster, die einander in die Quere kommen — und eine
 * Gesamtforderung, die einmal die des Hauses und einmal die eigene meint.
 *
 * Der Eigenanteil ist die Zahl, um die es geht. „Nahwärme 40.000,00 EUR" ist der
 * Bezug der ganzen Liegenschaft; wer ihn für den eigenen hält, hat sich um ein
 * Vielfaches vertan. Beide Zahlen stehen in derselben Zeile, deshalb liegt die
 * Unterscheidung in den Mustern.
 *
 * Das Vorzeichen bleibt draußen. „Abschlagszahlungen -400,00 EUR" ist eine geleistete
 * Zahlung von 400 Euro; das Minus ist die Sicht des Rechnungsstellers und keine Eigenschaft
 * des Betrags.
 *
 * Vollständigkeit ist nicht das Ziel. Was kein Muster trifft, entsteht nicht; geraten
 * wird nichts, und jede gefundene Angabe trägt ihre Fundstelle.
 */
final readonly class Dew21DocumentParser implements BillingDocumentParserInterface
{
    /** Ohne diesen Namen ist es keine Rechnung dieses Lieferanten. */
    private const string VENDOR = '/\bDEW\s?21\b/ui';

    /** Und ohne diese Überschrift ist es keine Jahresrechnung. */
    private const string SUBJECT = '/Jahresrechnung|Verbrauchsstelle|Abschlagsrechnung/ui';

    public function __construct(
        private GermanNotation $notation,
        #[Autowire('%app.billing_document.timeout%')]
        private int $timeout,
    ) {
    }

    public function name(): string
    {
        return 'DEW21';
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    /**
     * @param list<DocumentPage> $pages
     */
    public function supports(array $pages): bool
    {
        $text = DocumentPage::joined($pages);

        return 1 === preg_match(self::VENDOR, $text) && 1 === preg_match(self::SUBJECT, $text);
    }

    /**
     * @param list<DocumentPage> $pages
     *
     * @return list<ParsedValue>
     */
    public function parse(array $pages): array
    {
        $values = [];

        foreach ($pages as $page) {
            foreach ($this->linesOf($page->text) as $line => $content) {
                foreach ($this->valuesIn($content, $page, $line + 1) as $value) {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * Alles, was in dieser einen Zeile steht.
     *
     * Eine Zeile trägt hier oft zwei Beträge nebeneinander — die Kosten der Liegenschaft
     * und den eigenen Anteil. Nach dem ersten Treffer abzubrechen ließe den zweiten liegen.
     *
     * @return list<ParsedValue>
     */
    private function valuesIn(string $line, DocumentPage $page, int $lineNumber): array
    {
        $values = [];

        foreach ($this->patterns() as $pattern) {
            $raw = $pattern->findIn($line);

            if (null === $raw) {
                continue;
            }

            $interpreted = $this->notation->interpret($raw, $pattern->field->kind());

            // Was sich nicht deuten lässt, entsteht nicht. Ein Betrag, den niemand rechnen
            // kann, wäre in der Prüfmaske eine Zeile, die nichts zu bestätigen gibt.
            if (null === $interpreted) {
                continue;
            }

            $values[] = new ParsedValue(
                $pattern->field->value,
                $interpreted,
                $page->file,
                $page->number,
                trim($line),
                $pattern->unit,
                $lineNumber,
                $page->origin,
            );
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    private function linesOf(string $text): array
    {
        $lines = preg_split('/\R/u', $text);

        return false === $lines ? [] : $lines;
    }

    /**
     * Die Suchmuster, in der Reihenfolge, in der die Rechnung ihre Angaben führt.
     *
     * @return list<FieldPattern>
     */
    private function patterns(): array
    {
        // Das Vorzeichen steht vor der Fundgruppe und gehört nicht in den Wert.
        $amount = '-?\s*(?<value>\d{1,3}(?:\.\d{3})*,\d{2}|\d+,\d{2})\s*(?:EUR|€)';
        $date = '(?<value>\d{2}\.\d{2}\.\d{4})';
        $period = 'Jahresrechnung\s+für\s+den\s+Zeitraum\s+vom';

        return [
            new FieldPattern(BillingField::PeriodStart, '/'.$period.'\s*'.$date.'/u'),
            new FieldPattern(BillingField::PeriodEnd, '/'.$period.'\s*\d{2}\.\d{2}\.\d{4}\s*bis\s*'.$date.'/u'),
            // Die Bezugskosten der Liegenschaft: Sie stehen links in derselben Zeile wie
            // der eigene Anteil und sind ein Vielfaches davon.
            new FieldPattern(BillingField::PropertyHeatingCosts, '/(?:Nahwärme|Fernwärme)\s+\d{6,12}\s+'.$amount.'/u'),
            new FieldPattern(BillingField::PropertyWaterCosts, '/Wasser\s+\d{6,12}\s+'.$amount.'/u'),
            new FieldPattern(BillingField::TotalCosts, '/Rechnungsbetrag\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::AdvancePayments, '/Abschlagszahlungen[^0-9-]*'.$amount.'/u'),
            new FieldPattern(BillingField::AdditionalPayment, '/Gesamtforderung[^0-9]*(?:\d{2}\.\d{2}\.\d{4})?[^0-9-]*'.$amount.'/u'),
            new FieldPattern(BillingField::Credit, '/Guthaben\s*:?\s*'.$amount.'/u'),
        ];
    }
}
