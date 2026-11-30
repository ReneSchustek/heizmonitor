<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Review;

use App\Entity\MeterDevice;
use App\Enum\BillingField;
use App\Enum\ChainDefectKind;
use App\Enum\FindingSeverity;
use App\Enum\MeterKind;
use App\Service\Review\DeviceChainCheck;
use App\Service\Review\DeviceCoverageCheck;
use App\Service\Review\PeriodCheck;
use App\Tests\Support\BuildsReviewInput;
use App\ValueObject\ChainDefect;
use PHPUnit\Framework\TestCase;

/**
 * Die Prüfungen, die Zeiträume und Geräte betreffen.
 *
 * Ein Tag Unterschied im Abrechnungszeitraum ist einer zu viel. Wer eine Abrechnung über
 * 366 Tage gegen eine Periode über 365 stellt, vergleicht Verbräuche verschiedener Zeiträume
 * und hält den Unterschied für Verhalten.
 *
 * Eine Lücke in der Gerätekette ist ein nicht gezählter Zeitraum — und die Jahressumme
 * sieht trotzdem vollständig aus.
 */
final class StructureChecksTest extends TestCase
{
    use BuildsReviewInput;

    public function testAMatchingPeriodIsNoFinding(): void
    {
        self::assertSame(FindingSeverity::Normal, (new PeriodCheck())->check($this->reviewInput($this->soundFields()))[0]->severity);
    }

    public function testTheOffsetIsGivenInDays(): void
    {
        // Das Dokument beginnt drei Tage früher und endet einen Tag später.
        $fields = $this->soundFields();
        $fields[BillingField::PeriodStart->value] = '2024-11-28';
        $fields[BillingField::PeriodEnd->value] = '2025-12-01';

        $finding = (new PeriodCheck())->check($this->reviewInput($fields))[0];

        self::assertSame(FindingSeverity::Critical, $finding->severity);
        self::assertSame('-3', $finding->params['%start%']);
        self::assertSame('1', $finding->params['%end%']);
    }

    public function testWithoutDatesThePeriodCannotBeChecked(): void
    {
        self::assertSame(FindingSeverity::Notice, (new PeriodCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testEveryRoomWithAReadingIsCovered(): void
    {
        $room = $this->reviewRoom('Wohnzimmer', 1);
        $input = $this->reviewInput(readings: [$this->reading($room, '643')], rooms: [$room]);

        self::assertSame(FindingSeverity::Normal, (new DeviceCoverageCheck())->check($input)[0]->severity);
    }

    public function testARoomWithoutAReadingIsNamed(): void
    {
        // Nicht „irgendwo fehlt etwas", sondern welcher Raum — sonst sucht der Benutzer.
        $covered = $this->reviewRoom('Wohnzimmer', 1);
        $bare = $this->reviewRoom('Abstellkammer', 2);
        $input = $this->reviewInput(readings: [$this->reading($covered, '643')], rooms: [$covered, $bare]);

        $finding = (new DeviceCoverageCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Notice, $finding->severity);
        self::assertSame('1', $finding->params['%count%']);
        self::assertSame('Abstellkammer', $finding->params['%rooms%']);
    }

    public function testAKnownDeviceNumberIsNoFinding(): void
    {
        $input = $this->reviewInput(
            [BillingField::DeviceNumber->value => '11654649'],
            devices: [new MeterDevice($this->reviewUnit(), '11654649', MeterKind::HeatCostAllocator)],
        );

        self::assertSame(FindingSeverity::Normal, (new DeviceCoverageCheck())->check($input)[1]->severity);
    }

    public function testAnUnknownDeviceNumberIsAFinding(): void
    {
        $input = $this->reviewInput(
            [BillingField::DeviceNumber->value => '99999999'],
            devices: [new MeterDevice($this->reviewUnit(), '11654649', MeterKind::HeatCostAllocator)],
        );

        $finding = (new DeviceCoverageCheck())->check($input)[1];

        self::assertSame(FindingSeverity::Remarkable, $finding->severity);
        self::assertSame('device_unknown', $finding->rule);
        self::assertSame('99999999', $finding->params['%devices%']);
        self::assertNotNull($finding->source);
    }

    public function testAnUnbrokenChainIsNoFinding(): void
    {
        self::assertSame(FindingSeverity::Normal, (new DeviceChainCheck())->check($this->reviewInput())[0]->severity);
    }

    public function testAnUndocumentedGapIsOnlyANotice(): void
    {
        // Ohne Tauschprotokoll können es auch zwei voneinander unabhängige Heizkörper sein.
        $input = $this->reviewInput(defects: [$this->defect(false)]);

        $finding = (new DeviceChainCheck())->check($input)[0];

        self::assertSame(FindingSeverity::Notice, $finding->severity);
        self::assertSame('1', $finding->params['%gaps%']);
        self::assertSame('Bad', $finding->params['%rooms%']);
    }

    public function testADocumentedChangeThatDoesNotAddUpWeighsHeavier(): void
    {
        $input = $this->reviewInput(defects: [$this->defect(true)]);

        self::assertSame(FindingSeverity::Remarkable, (new DeviceChainCheck())->check($input)[0]->severity);
    }

    public function testEveryRuleKeepsItsKey(): void
    {
        self::assertSame('period', (new PeriodCheck())->key());
        self::assertSame('device_coverage', (new DeviceCoverageCheck())->key());
        self::assertSame('device_chain', (new DeviceChainCheck())->key());
    }

    private function defect(bool $documented): ChainDefect
    {
        $room = $this->reviewRoom('Bad', 3);
        $earlier = new MeterDevice($this->reviewUnit(), '11654649', MeterKind::HeatCostAllocator);
        $later = new MeterDevice($this->reviewUnit(), '21956341', MeterKind::HeatCostAllocator);
        $earlier->setRoom($room);
        $later->setRoom($room);

        return new ChainDefect(
            ChainDefectKind::Gap,
            $room,
            $earlier,
            $later,
            new \DateTimeImmutable('2025-05-13'),
            new \DateTimeImmutable('2025-05-20'),
            $documented,
        );
    }
}
