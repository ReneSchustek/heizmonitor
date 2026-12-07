<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Anomaly;

use App\Enum\AnomalyKind;
use App\Service\Anomaly\ActivityVersusConsumptionDetector;
use App\Service\Anomaly\ConsumptionJumpDetector;
use App\Service\Anomaly\DeviceChangeInPeriodDetector;
use App\Service\Anomaly\EstimatedReadingDetector;
use App\Service\Anomaly\UnknownMeterDeviceDetector;
use App\Tests\Support\BuildsAnomalyInput;
use App\ValueObject\AnomalyBilling;
use App\ValueObject\AnomalyInput;
use App\ValueObject\AnomalyObservation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Regeln, die an der Abrechnung hängen.
 *
 * Sie werden nur im nächtlichen Lauf geprüft. Eine Verbrauchsänderung ändert sich nicht in
 * fünf Minuten; die Daten dafür so oft zu holen wäre Last ohne Erkenntnis.
 *
 * Heizaktivität ist nicht Verbrauch. Die Gegenüberstellung vergleicht zwei Veränderungsraten
 * und nennt den Abstand in Prozentpunkten; umgerechnet wird nichts.
 */
#[CoversClass(ConsumptionJumpDetector::class)]
#[CoversClass(EstimatedReadingDetector::class)]
#[CoversClass(DeviceChangeInPeriodDetector::class)]
#[CoversClass(UnknownMeterDeviceDetector::class)]
#[CoversClass(ActivityVersusConsumptionDetector::class)]
#[CoversClass(AnomalyInput::class)]
#[CoversClass(AnomalyBilling::class)]
#[CoversClass(AnomalyObservation::class)]
final class BillingAnomalyDetectorsTest extends TestCase
{
    use BuildsAnomalyInput;

    public function testALargeConsumptionChangeIsReported(): void
    {
        $found = (new ConsumptionJumpDetector())->detect($this->withBilling(
            $this->anomalyBilling(consumptionChange: [7 => 70.0]),
        ));

        self::assertCount(1, $found);
        self::assertSame(AnomalyKind::ConsumptionJump, $found[0]->kind);
        self::assertSame('70', $found[0]->values['%percent%']);
    }

    public function testASmallConsumptionChangeIsNotReported(): void
    {
        $found = (new ConsumptionJumpDetector())->detect($this->withBilling(
            $this->anomalyBilling(consumptionChange: [7 => 10.0]),
        ));

        self::assertSame([], $found);
    }

    public function testALargeDropIsReportedJustLikeALargeRise(): void
    {
        // Ein Verbrauch, der um siebzig Prozent einbricht, ist genauso erklärungsbedürftig
        // wie einer, der um siebzig Prozent steigt.
        $found = (new ConsumptionJumpDetector())->detect($this->withBilling(
            $this->anomalyBilling(consumptionChange: [7 => -70.0]),
        ));

        self::assertCount(1, $found);
    }

    public function testWithoutBillingDataNothingIsReported(): void
    {
        self::assertSame([], (new ConsumptionJumpDetector())->detect($this->anomalyInput()));
    }

    public function testAnEstimatedReadingIsReported(): void
    {
        $found = (new EstimatedReadingDetector())->detect($this->withBilling(
            $this->anomalyBilling(estimated: [7 => true]),
        ));

        self::assertCount(1, $found);
        self::assertSame('Bad', $found[0]->values['%room%']);
    }

    public function testAMeasuredReadingIsNotReported(): void
    {
        $found = (new EstimatedReadingDetector())->detect($this->withBilling(
            $this->anomalyBilling(estimated: [7 => false]),
        ));

        self::assertSame([], $found);
    }

    public function testADeviceChangeInThePeriodIsReported(): void
    {
        $found = (new DeviceChangeInPeriodDetector())->detect($this->withBilling(
            $this->anomalyBilling(deviceChange: [7 => true]),
        ));

        self::assertCount(1, $found);
        self::assertSame('Abrechnung 2024/2025', $found[0]->values['%period%']);
    }

    public function testAnUnchangedDeviceIsNotReported(): void
    {
        $found = (new DeviceChangeInPeriodDetector())->detect($this->withBilling(
            $this->anomalyBilling(deviceChange: [7 => false]),
        ));

        self::assertSame([], $found);
    }

    public function testUnknownNumbersOfSeveralUnitsBecomeOneReport(): void
    {
        $input = $this->withBillings([
            $this->anomalyBilling(unknownDevices: ['12345']),
            $this->anomalyBilling(unknownDevices: ['67890', '12345']),
        ]);

        $found = (new UnknownMeterDeviceDetector())->detect($input);

        self::assertCount(1, $found);
        self::assertSame('12345, 67890', $found[0]->values['%devices%']);
    }

    public function testAnUnknownMeterNumberIsReported(): void
    {
        $found = (new UnknownMeterDeviceDetector())->detect($this->withBilling(
            $this->anomalyBilling(unknownDevices: ['12345', '67890']),
        ));

        self::assertCount(1, $found);
        self::assertSame('2', $found[0]->values['%count%']);
        self::assertSame('12345, 67890', $found[0]->values['%devices%']);
        // Sie hängt am Objekt und nicht an einem Raum: Zu welchem sie gehörte, ist ja gerade
        // die offene Frage.
        self::assertNull($found[0]->room);
    }

    public function testOnlyKnownMeterNumbersAreNotReported(): void
    {
        $found = (new UnknownMeterDeviceDetector())->detect($this->withBilling($this->anomalyBilling()));

        self::assertSame([], $found);
    }

    public function testAWideGapBetweenActivityAndConsumptionIsReported(): void
    {
        $found = (new ActivityVersusConsumptionDetector())->detect($this->withBilling(
            $this->anomalyBilling(divergence: [7 => 60.0]),
        ));

        self::assertCount(1, $found);
        self::assertSame('60', $found[0]->values['%points%']);
    }

    public function testANarrowGapIsNotReported(): void
    {
        $found = (new ActivityVersusConsumptionDetector())->detect($this->withBilling(
            $this->anomalyBilling(divergence: [7 => 20.0]),
        ));

        self::assertSame([], $found);
    }

    public function testAnImmeasurableGapIsNotReported(): void
    {
        // Leer ist nicht null: Ohne beide Veränderungsraten gibt es keinen Abstand.
        $found = (new ActivityVersusConsumptionDetector())->detect($this->withBilling(
            $this->anomalyBilling(divergence: [7 => null]),
        ));

        self::assertSame([], $found);
    }

    public function testAChangeForARoomThatIsGoneIsNotReported(): void
    {
        // Die Abrechnungsregeln arbeiten mit Kennungen. Gehört eine zu keinem geführten Raum
        // mehr, gibt es keinen Namen für den Befund — und ohne Namen keinen Befund.
        $found = (new ConsumptionJumpDetector())->detect($this->withBilling(
            $this->anomalyBilling(consumptionChange: [999 => 70.0]),
        ));

        self::assertSame([], $found);
    }

    private function withBilling(AnomalyBilling $billing): AnomalyInput
    {
        return $this->anomalyInput(
            tiles: [$this->anomalyTile($this->anomalyRoom(), 21.0, 21.0)],
            billing: $billing,
        );
    }

    /**
     * @param list<AnomalyBilling> $billings
     */
    private function withBillings(array $billings): AnomalyInput
    {
        $input = $this->anomalyInput();

        return new AnomalyInput(
            $input->property,
            $input->moment,
            $input->tiles,
            $input->devices,
            $input->windowOpen,
            $input->intervals,
            $input->meanMinutes,
            $billings,
            $input->policy,
        );
    }
}
