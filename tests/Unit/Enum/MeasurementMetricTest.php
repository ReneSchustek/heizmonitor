<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\Capability;
use App\Enum\MeasurementMetric;
use App\Enum\OperatingMode;
use PHPUnit\Framework\TestCase;

/**
 * Was in einer Zeitreihe steht — und was nicht.
 */
final class MeasurementMetricTest extends TestCase
{
    public function testEveryReadingCapabilityHasItsMetric(): void
    {
        self::assertSame(MeasurementMetric::Temperature, MeasurementMetric::fromCapability(Capability::TemperatureRead));
        self::assertSame(MeasurementMetric::Target, MeasurementMetric::fromCapability(Capability::TemperatureTarget));
        self::assertSame(MeasurementMetric::Energy, MeasurementMetric::fromCapability(Capability::EnergyRead));
    }

    public function testAWritingCapabilityIsNoTimeSeries(): void
    {
        // Ein Befehl ist kein Messwert: „Solltemperatur setzen" erzeugt keine Zeitreihe,
        // „eingestellte Solltemperatur" schon.
        self::assertNull(MeasurementMetric::fromCapability(Capability::TemperatureWrite));
        self::assertNull(MeasurementMetric::fromCapability(Capability::SwitchWrite));
    }

    public function testWhatIsSetStaysSetAndWhatIsMeasuredDoesNot(): void
    {
        // Zwischen zwei Sollwerten wurde nichts verstellt; zwischen zwei Messungen ist die
        // Temperatur gewandert. Der Verlauf zeichnet das eine als Treppe, das andere als Kurve.
        self::assertTrue(MeasurementMetric::Target->holdsValue());
        self::assertTrue(MeasurementMetric::Window->holdsValue());
        self::assertTrue(MeasurementMetric::Mode->holdsValue());
        self::assertTrue(MeasurementMetric::Heating->holdsValue());

        self::assertFalse(MeasurementMetric::Temperature->holdsValue());
        self::assertFalse(MeasurementMetric::Valve->holdsValue());
        self::assertFalse(MeasurementMetric::Energy->holdsValue());
    }

    public function testEveryMetricNamesItsUnit(): void
    {
        self::assertSame('°C', MeasurementMetric::Temperature->unit());
        self::assertSame('%', MeasurementMetric::Valve->unit());
        self::assertSame('W', MeasurementMetric::Power->unit());
        self::assertSame('kWh', MeasurementMetric::Energy->unit());
    }

    public function testWhatIsNoQuantityCarriesNoUnit(): void
    {
        self::assertSame('', MeasurementMetric::Window->unit());
        self::assertSame('', MeasurementMetric::Mode->unit());
        self::assertFalse(MeasurementMetric::Window->isNumeric());
        self::assertFalse(MeasurementMetric::Mode->isNumeric());
        self::assertTrue(MeasurementMetric::Temperature->isNumeric());
    }

    public function testAValveIsShownWithoutDecimals(): void
    {
        // 37,4 Prozent behaupten eine Genauigkeit, die kein Stellantrieb hat.
        self::assertSame(0, MeasurementMetric::Valve->decimals());
        self::assertSame(1, MeasurementMetric::Temperature->decimals());
    }

    public function testEveryMetricHasItsOwnLabel(): void
    {
        $labels = array_map(static fn (MeasurementMetric $metric): string => $metric->label(), MeasurementMetric::cases());

        self::assertSame($labels, array_unique($labels));
        self::assertSame('metric.temperature', MeasurementMetric::Temperature->label());
    }

    public function testAnOperatingModeSurvivesTheDetourTroughItsCode(): void
    {
        foreach (OperatingMode::cases() as $mode) {
            self::assertSame($mode, OperatingMode::fromCode($mode->code()));
        }
    }

    public function testAnUnknownCodeIsNoMode(): void
    {
        // Lieber keine Auskunft als eine erfundene.
        self::assertNull(OperatingMode::fromCode(99));
    }

    public function testEveryModeHasItsOwnLabel(): void
    {
        $labels = array_map(static fn (OperatingMode $mode): string => $mode->label(), OperatingMode::cases());

        self::assertSame($labels, array_unique($labels));
        self::assertSame('mode.auto', OperatingMode::Automatic->label());
    }
}
