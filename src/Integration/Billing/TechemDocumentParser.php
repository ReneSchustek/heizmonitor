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
 * Liest eine Heizkostenabrechnung von Techem.
 *
 * Vollständigkeit ist nicht das Ziel. Ein Abrechnungsformular ändert sich, ohne dass
 * jemand Bescheid sagt; ein Auswerter, der behauptet, alles zu finden, hat beim nächsten
 * Jahrgang unrecht. Dass nichts falsch Erkanntes unbemerkt durchgeht, sichern die
 * Prüfmaske und die Fundstelle, die jeder Wert hier trägt.
 *
 * Beschriftungen sind Jahrgangssache. „Abrechnungszeitraum" und „Nutzungszeitraum",
 * „Gesamtkosten" und „Gesamtbetrag" meinen dasselbe. Die Muster führen die Schreibweisen
 * nebeneinander; was keine davon trifft, wird nicht erkannt und bleibt leer.
 *
 * Ein fremdes Dokument wird abgewiesen, nicht geraten. `supports()` fragt den Inhalt und
 * nicht den Dateinamen: Wie eine Datei heißt, sagt nichts darüber, wer sie geschrieben hat.
 *
 * Er erfährt nicht, woher sein Text kam. Ob ihn ein PDF mitbrachte oder eine
 * Texterkennung ihn aus einer Aufnahme geholt hat, steht am Wert und nicht in den Mustern.
 * Wüsste er es, wanderten zwei Formfragen hinein — die saubere Schreibweise eines PDF und
 * die zerfranste einer Erkennung.
 */
final readonly class TechemDocumentParser implements BillingDocumentParserInterface
{
    /** Ohne diesen Namen ist es keine Abrechnung dieses Hauses. */
    private const string VENDOR = '/\bTechem\b/ui';

    /** Und ohne eine dieser Überschriften ist es keine Abrechnung. */
    private const string SUBJECT = '/Heizkostenabrechnung|Heiz-\s*und\s*Warmwasserkosten|Abrechnungszeitraum|Nutzungszeitraum/ui';

    public function __construct(
        private GermanNotation $notation,
        #[Autowire('%app.billing_document.timeout%')]
        private int $timeout,
    ) {
    }

    public function name(): string
    {
        return 'Techem';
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
     * Eine Zeile trägt bei Techem oft mehrere Angaben nebeneinander — Gerät, Raum,
     * Leistung, Einheiten. Nach dem ersten Treffer abzubrechen ließe den Rest der Zeile
     * liegen.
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
     * Die Suchmuster, in der Reihenfolge, in der eine Abrechnung ihre Angaben führt.
     *
     * @return list<FieldPattern>
     */
    private function patterns(): array
    {
        $amount = '(?<value>\d{1,3}(?:\.\d{3})*,\d{2}|\d+,\d{2})\s*(?:EUR|€)';
        $number = '(?<value>\d{1,3}(?:\.\d{3})*(?:,\d+)?|\d+(?:,\d+)?)';
        $date = '(?<value>\d{2}\.\d{2}\.\d{4})';
        $range = '(?:Abrechnungszeitraum|Nutzungszeitraum|Abrechnungsperiode)';

        // Auf dem gedruckten Formular steht der Zeitraum unter seiner Überschrift und nicht
        // dahinter: „Zeitraum 01.12.2024 - 30.11.2025". Die Überschrift trägt dann die Zeile
        // darüber, und ein Muster, das sie verlangt, findet nichts.
        $span = '(?:'.$range.'|Zeitraum)';

        return [
            new FieldPattern(BillingField::PeriodStart, '/'.$span.'\D{0,4}'.$date.'/u'),
            new FieldPattern(BillingField::PeriodEnd, '/'.$span.'\D{0,4}\d{2}\.\d{2}\.\d{4}\s*(?:bis|-|–)\s*'.$date.'/u'),
            new FieldPattern(BillingField::DeviceNumber, '/(?:Gerätenummer|Gerät)\s*:?\s*(?<value>\d{6,12})/u'),
            new FieldPattern(BillingField::RoomName, '/\bRaum\s*:?\s+(?<value>\S.*?)(?=\s{2,}|$)/u'),
            new FieldPattern(BillingField::RadiatorOutput, '/(?:Heizkörperleistung|Leistung)\s*:?\s*'.$number.'\s*W\b/u', 'W'),
            new FieldPattern(BillingField::ConsumptionUnits, '/Verbrauchseinheiten\s*:?\s*'.$number.'/u'),
            new FieldPattern(BillingField::ReferenceDate, '/(?:Stichtagswert|Stichtag)\s*:?\s*'.$date.'/u'),
            new FieldPattern(BillingField::EstimatedValue, '/(?:Schätzwert|Schätzung)\s*:?\s*'.$number.'/u'),
            new FieldPattern(BillingField::LnMarking, '/(?:^|\s)(?<value>LN)(?=\s|$)/u'),
            new FieldPattern(BillingField::WaterConsumption, '/Wasserverbrauch\s*:?\s*'.$number.'\s*(?:m³|m3)/u', 'm³'),
            // Das gedruckte Formular führt die Liegenschaft und den eigenen Anteil
            // nebeneinander. Wer „Gesamtkosten Heizungsanlage 40.000,00 EUR" für den
            // eigenen Anteil hält, hat sich um ein Vielfaches vertan. Deshalb stehen die
            // Muster des Hauses vor denen des Anteils.
            new FieldPattern(BillingField::PropertyHeatingCosts, '/(?:Gesamtkosten\s+Heizungsanlage|Gesamtheizkosten)\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::PropertyWaterCosts, '/Gesamtkosten\s+(?:Kalt)?[Ww]asserkosten\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::BaseCosts, '/Grundkosten\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::ConsumptionCosts, '/(?:Verbrauchskosten|Wärmekosten)\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::TotalCosts, '/(?:Gesamtkosten|Gesamtbetrag)\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::AdvancePayments, '/(?:Vorauszahlungen|Vorauszahlung|Abschlagszahlungen)\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::AdditionalPayment, '/(?:Nachzahlung|Nachforderung)\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::Credit, '/Guthaben\s*:?\s*'.$amount.'/u'),
            new FieldPattern(BillingField::DistributionKey, '/Verteilerschlüssel\s*:?\s*(?<value>\S.*?)\s*$/u'),
        ];
    }
}
