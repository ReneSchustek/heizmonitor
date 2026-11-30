<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentPage;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\Entity\User;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Das Dokument selbst — Zustände, Zeitraum und die Frage, welcher Wert gilt.
 *
 * Der Zustand steht am Dokument selbst und wird nicht aus dem Ablauf abgeleitet. Erst
 * `adopt()` setzt ihn auf übernommen und vermerkt zugleich Zeitpunkt und Person.
 */
#[CoversClass(BillingDocument::class)]
final class BillingDocumentTest extends TestCase
{
    public function testAFreshDocumentIsOnlyUploaded(): void
    {
        $document = $this->document();

        self::assertSame(BillingDocumentState::Uploaded, $document->getState());
        self::assertFalse($document->isAdopted());
        self::assertSame([], $document->getValues());
        self::assertNull($document->getParserName());
        self::assertNull($document->getPeriod());
        self::assertSame(1024, $document->getByteSize());
        self::assertSame('abrechnung.pdf', $document->getOriginalName());
        self::assertSame(str_repeat('0', 64), $document->getChecksum());
        self::assertSame([], $document->getPages());
    }

    public function testTheDetectedRangeIsHeldAsPlainDays(): void
    {
        $document = $this->document();

        $document->markParsed(
            'Stellvertreter',
            new \DateTimeImmutable('2024-12-01 13:45:00'),
            new \DateTimeImmutable('2025-11-30 13:45:00'),
        );

        self::assertSame(BillingDocumentState::Parsed, $document->getState());
        self::assertSame('Stellvertreter', $document->getParserName());
        // Eine Abrechnung nennt Tage, keine Uhrzeiten. Eine mitgeschleppte Stunde täuschte
        // eine Genauigkeit vor, die das Dokument nicht hat.
        self::assertSame('2024-12-01 00:00', $document->getDetectedStart()?->format('Y-m-d H:i'));
        self::assertSame('2025-11-30 00:00', $document->getDetectedEnd()?->format('Y-m-d H:i'));
    }

    public function testADocumentWithoutARangeSaysSo(): void
    {
        $document = $this->document();

        $document->markParsed('Stellvertreter', null, null);

        self::assertNull($document->getDetectedStart());
        self::assertNull($document->getDetectedEnd());
    }

    public function testAdoptingHoldsTheMomentAndThePerson(): void
    {
        $document = $this->document();
        $moment = new \DateTimeImmutable('2026-09-03 12:00:00');
        $user = new User('verwalter@example.org', 'Konto', 'de', 'Europe/Berlin', $moment);

        $document->adopt($moment, $user);

        self::assertTrue($document->isAdopted());
        self::assertSame($moment, $document->getAdoptedAt());
        self::assertSame($user, $document->getAdoptedBy());
    }

    public function testARejectedDocumentIsNotAdopted(): void
    {
        $document = $this->document();

        $document->reject();

        self::assertSame(BillingDocumentState::Rejected, $document->getState());
        self::assertFalse($document->isAdopted());
    }

    public function testForgettingTheValuesLeavesTheDocumentItself(): void
    {
        $document = $this->document();
        $document->addValue($this->value($document, BillingField::TotalCosts));

        $document->forgetValues();

        self::assertSame([], $document->getValues());
    }

    public function testOneFileCarriesEveryPageAndSeveralFilesOnePageEach(): void
    {
        // Ein PDF bringt alle Seiten in einer Datei mit; eine abfotografierte Abrechnung
        // hat eine Datei je Seite. Davon hängt ab, wo die Fundstelle „Seite 7" liegt.
        $single = $this->document();
        $single->addPage(new BillingDocumentPage($single, 1, 'abrechnung.pdf', 'a1b2c3', 1024));

        self::assertFalse($single->isPagePerFile());
        self::assertSame('a1b2c3', $single->fileFor(7)?->getStoredName());

        $photographed = $this->document();
        $photographed->addPage(new BillingDocumentPage($photographed, 1, 'IMG_1.jpg', 'aa', 512));
        $photographed->addPage(new BillingDocumentPage($photographed, 2, 'IMG_2.jpg', 'bb', 512));

        self::assertTrue($photographed->isPagePerFile());
        self::assertSame(2, $photographed->countPages());
        self::assertSame('bb', $photographed->fileFor(2)?->getStoredName());
        self::assertNull($photographed->fileFor(3));
    }

    public function testOnlyACountingValueIsTheEffectiveOne(): void
    {
        $document = $this->document();
        $open = $this->value($document, BillingField::TotalCosts);
        $document->addValue($open);

        self::assertNull($document->effectiveValueOf(BillingField::TotalCosts));

        $open->confirm();

        self::assertSame($open, $document->effectiveValueOf(BillingField::TotalCosts));
    }

    public function testARepeatedFieldHasNoSingleEffectiveValue(): void
    {
        $document = $this->document();
        $value = $this->value($document, BillingField::DeviceNumber);
        $value->confirm();
        $document->addValue($value);

        // Acht Heizkostenverteiler haben acht Gerätenummern. Eine davon als „die" zu
        // liefern wäre für die anderen sieben falsch.
        self::assertNull($document->effectiveValueOf(BillingField::DeviceNumber));
    }

    public function testTheDocumentKnowsItsPropertyThroughItsUnit(): void
    {
        $moment = new \DateTimeImmutable('2026-09-03 10:00:00');
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $moment);
        $unit = new Unit($property, 'Wohnung');
        $document = new BillingDocument($unit, 'abrechnung.pdf', str_repeat('0', 64), 1024, $moment);

        self::assertSame($property, $document->getProperty());
        self::assertSame($unit, $document->getUnit());
    }

    public function testThePeriodAndTheNoteCanBeSetAndRemoved(): void
    {
        $moment = new \DateTimeImmutable('2026-09-03 10:00:00');
        $document = $this->document();
        $period = new BillingPeriod(
            $document->getUnit(),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );

        $document->setPeriod($period);
        $document->setNote('Nachgereicht');
        $document->setUploadedBy(new User('verwalter@example.org', 'Konto', 'de', 'Europe/Berlin', $moment));

        self::assertSame($period, $document->getPeriod());
        self::assertSame('Nachgereicht', $document->getNote());
        self::assertNotNull($document->getUploadedBy());

        $document->setPeriod(null);
        $document->setNote(null);

        self::assertNull($document->getPeriod());
        self::assertNull($document->getNote());
    }

    public function testTheUploadMomentIsHeldAsGiven(): void
    {
        $moment = new \DateTimeImmutable('2026-09-03 10:00:00');
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $moment);
        $document = new BillingDocument(new Unit($property, 'Wohnung'), 'abrechnung.pdf', str_repeat('0', 64), 1024, $moment);

        self::assertSame($moment, $document->getUploadedAt());
        self::assertNull($document->getAdoptedAt());
        self::assertNull($document->getAdoptedBy());
    }

    private function value(BillingDocument $document, BillingField $field): BillingDocumentValue
    {
        return BillingDocumentValue::detected($document, $field, 0, 1, 'Zeile', '1100.75');
    }

    private function document(): BillingDocument
    {
        $moment = new \DateTimeImmutable('2026-09-03 10:00:00');
        $property = new Property('Haus', 'Europe/Berlin', 'EUR', $moment);

        return new BillingDocument(
            new Unit($property, 'Wohnung'),
            'abrechnung.pdf',
            str_repeat('0', 64),
            1024,
            $moment,
        );
    }
}
