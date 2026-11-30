<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Service\DeviceBlocks;
use App\ValueObject\DeviceBlock;
use PHPUnit\Framework\TestCase;

/**
 * Die Zerlegung einer Abrechnung in ihre Erfassungsgeräte.
 *
 * Die Gerätenummer beginnt ein Gerät. Mehr Struktur gibt ein Textauszug nicht her, und
 * mehr anzunehmen hieße, sich eine Tabelle auszudenken, die im Dokument nicht steht.
 */
final class DeviceBlocksTest extends TestCase
{
    public function testEachDeviceNumberStartsANewBlock(): void
    {
        $document = $this->document();
        $values = [
            $this->value($document, BillingField::PeriodStart, '2024-12-01'),
            $this->value($document, BillingField::DeviceNumber, '123456789'),
            $this->value($document, BillingField::RoomName, 'Wohnzimmer'),
            $this->value($document, BillingField::RadiatorOutput, '1500'),
            $this->value($document, BillingField::ConsumptionUnits, '412.0'),
            $this->value($document, BillingField::DeviceNumber, '123456790'),
            $this->value($document, BillingField::RoomName, 'Bad'),
            $this->value($document, BillingField::ConsumptionUnits, '118.5'),
        ];

        $blocks = (new DeviceBlocks())->of($values);

        self::assertCount(2, $blocks);
        self::assertSame('123456789', $blocks[0]->number);
        self::assertSame('Wohnzimmer', $blocks[0]->roomName);
        self::assertSame('1500', $blocks[0]->radiatorOutput);
        self::assertSame('412.0', $blocks[0]->consumption);
        self::assertSame('123456790', $blocks[1]->number);
        self::assertSame('Bad', $blocks[1]->roomName);
        self::assertNull($blocks[1]->radiatorOutput);
    }

    public function testWhatStandsBeforeTheFirstDeviceBelongsToNoDevice(): void
    {
        // Abrechnungszeitraum und Gesamtkosten stehen oben auf der Seite. Sie einem Gerät
        // zuzuschlagen, nur weil sie vorher kamen, erfände eine Zugehörigkeit.
        $document = $this->document();
        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::RoomName, 'Flur'),
            $this->value($document, BillingField::ConsumptionUnits, '99'),
            $this->value($document, BillingField::DeviceNumber, '123456789'),
        ]);

        self::assertCount(1, $blocks);
        self::assertNull($blocks[0]->roomName);
        self::assertFalse($blocks[0]->hasConsumption());
    }

    public function testAnEstimateIsTheConsumptionAndCarriesItsMark(): void
    {
        $document = $this->document();
        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::DeviceNumber, '123456790'),
            $this->value($document, BillingField::EstimatedValue, '118.5'),
        ]);

        self::assertCount(1, $blocks);
        self::assertSame('118.5', $blocks[0]->consumption);
        self::assertTrue($blocks[0]->estimated);
        self::assertTrue($blocks[0]->hasConsumption());
    }

    public function testAReadValueBeatsTheEstimateButTheMarkStays(): void
    {
        // Weist die Abrechnung beides aus, gilt der abgelesene Wert. Dass daneben eine
        // Schätzung stand, bleibt trotzdem sichtbar.
        $document = $this->document();
        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::DeviceNumber, '123456790'),
            $this->value($document, BillingField::ConsumptionUnits, '120'),
            $this->value($document, BillingField::EstimatedValue, '118.5'),
        ]);

        self::assertSame('120', $blocks[0]->consumption);
        self::assertTrue($blocks[0]->estimated);
    }

    public function testTheTenantChangeMarkIsCarried(): void
    {
        $document = $this->document();
        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::DeviceNumber, '123456790'),
            $this->value($document, BillingField::LnMarking, 'LN'),
        ]);

        self::assertTrue($blocks[0]->tenantChange);
    }

    public function testTheFirstValuePerFieldCounts(): void
    {
        // Eine zweite Verbrauchsangabe innerhalb desselben Geräts gehört woanders hin —
        // geraten wird nicht, welche der beiden gemeint war.
        $document = $this->document();
        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::DeviceNumber, '123456789'),
            $this->value($document, BillingField::ConsumptionUnits, '412'),
            $this->value($document, BillingField::ConsumptionUnits, '999'),
        ]);

        self::assertSame('412', $blocks[0]->consumption);
    }

    public function testADiscardedValueDoesNotComeBackThroughTheBlock(): void
    {
        // Wer eine Zeile beim Prüfen verworfen hat, wollte sie los sein.
        $document = $this->document();
        $discarded = $this->value($document, BillingField::ConsumptionUnits, '412');
        $discarded->discard();

        $blocks = (new DeviceBlocks())->of([
            $this->value($document, BillingField::DeviceNumber, '123456789'),
            $discarded,
        ]);

        self::assertFalse($blocks[0]->hasConsumption());
    }

    public function testADiscardedDeviceNumberStartsNoBlock(): void
    {
        $document = $this->document();
        $discarded = $this->value($document, BillingField::DeviceNumber, '123456789');
        $discarded->discard();

        self::assertSame([], (new DeviceBlocks())->of([$discarded]));
    }

    public function testTheCorrectedNumberIsTheOneThatCounts(): void
    {
        $document = $this->document();
        $value = $this->value($document, BillingField::DeviceNumber, '12345678');
        $value->correct('123456789', new \DateTimeImmutable('2026-09-04'), null);

        $blocks = (new DeviceBlocks())->of([$value]);

        self::assertSame('123456789', $blocks[0]->number);
    }

    public function testTheValuesAreReadInDocumentOrderNoMatterHowTheyArrive(): void
    {
        // Die laufende Nummer sagt, wo etwas stand — nicht die Reihenfolge, in der es aus
        // der Datenbank kommt.
        $document = $this->document();
        $number = $this->value($document, BillingField::DeviceNumber, '123456789');
        $room = $this->value($document, BillingField::RoomName, 'Wohnzimmer');

        $blocks = (new DeviceBlocks())->of([$room, $number]);

        self::assertCount(1, $blocks);
        self::assertSame('Wohnzimmer', $blocks[0]->roomName);
    }

    public function testAnEmptyDocumentYieldsNoBlocks(): void
    {
        self::assertSame([], (new DeviceBlocks())->of([]));
    }

    public function testTheBlockKeepsTheFindingPlaceOfEveryValue(): void
    {
        $document = $this->document();
        $number = $this->value($document, BillingField::DeviceNumber, '123456789');
        $consumption = $this->value($document, BillingField::ConsumptionUnits, '412');

        $blocks = (new DeviceBlocks())->of([$number, $consumption]);

        self::assertInstanceOf(DeviceBlock::class, $blocks[0]);
        self::assertSame($number, $blocks[0]->numberSource);
        self::assertSame($consumption, $blocks[0]->consumptionSource);
    }

    /**
     * Eine geprüfte Angabe. Bestätigt, weil die Blockbildung nur zählende Werte sieht —
     * ein offener Wert ist einer, den noch niemand angesehen hat.
     */
    private function value(BillingDocument $document, BillingField $field, string $value): BillingDocumentValue
    {
        static $sequence = 0;

        $detected = BillingDocumentValue::detected($document, $field, $sequence++, 1, $value, $value);
        $detected->confirm();

        return $detected;
    }

    private function document(): BillingDocument
    {
        return new BillingDocument(
            new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung'),
            'abrechnung.pdf',
            str_repeat('a', 64),
            1024,
            new \DateTimeImmutable('2026-09-04'),
        );
    }
}
