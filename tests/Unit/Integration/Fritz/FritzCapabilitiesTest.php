<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Enum\Capability;
use App\Integration\Fritz\FritzCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * Die Abbildung der gemeldeten Merkmale auf Fähigkeiten.
 *
 * Sie entscheidet darüber, welche Steuerbefehle die Anwendung einem Gerät überhaupt
 * anbietet — eine falsche Zeile hier führt zu einem Befehl, den das Gerät nicht kennt.
 */
final class FritzCapabilitiesTest extends TestCase
{
    public function testARegulatorCanSetItsTargetTemperature(): void
    {
        $capabilities = (new FritzCapabilities())->capabilitiesOf(64);

        self::assertContains(Capability::TemperatureWrite, $capabilities);
        self::assertContains(Capability::TemperatureTarget, $capabilities);
    }

    public function testNothingIsOfferedThatTheConnectionCannotCarryOut(): void
    {
        $capabilities = (new FritzCapabilities())->capabilitiesOf(64 | 128 | 256 | 512);
        $writing = array_values(array_filter(
            $capabilities,
            static fn (Capability $capability): bool => str_ends_with($capability->value, '.write'),
        ));

        self::assertEqualsCanonicalizing(
            [Capability::TemperatureWrite, Capability::VacationWrite, Capability::SwitchWrite],
            $writing,
        );
        self::assertNotContains(Capability::ValveRead, $capabilities);
    }

    public function testADeviceWithoutKnownBitsCanNothing(): void
    {
        self::assertSame([], (new FritzCapabilities())->capabilitiesOf(0));
    }

    public function testSeveralBitsAddUpWithoutDuplicates(): void
    {
        // Regler und Temperatursensor melden beide eine Temperatur. Zweimal dieselbe
        // Fähigkeit wäre in der Oberfläche eine doppelte Zeile.
        $capabilities = (new FritzCapabilities())->capabilitiesOf(64 | 256);

        self::assertSame(\count($capabilities), \count(array_unique($capabilities, \SORT_REGULAR)));
        self::assertContains(Capability::TemperatureRead, $capabilities);
    }

    public function testASwitchWithMeteringCanSwitchAndMeasure(): void
    {
        $capabilities = (new FritzCapabilities())->capabilitiesOf(128 | 512);

        self::assertContains(Capability::SwitchWrite, $capabilities);
        self::assertContains(Capability::EnergyRead, $capabilities);
    }

    public function testWhatIsNotSupportedIsRecordedAndNotDropped(): void
    {
        // Ein neues Gerätemodell soll sichtbar mehr können, als die Anwendung bedient —
        // stillschweigend verworfen wüsste niemand davon.
        self::assertSame(['light'], (new FritzCapabilities())->unsupportedOf(4));
        self::assertSame([], (new FritzCapabilities())->unsupportedOf(64));
    }

    public function testHumidityIsNotedWhereARealBoxReportsIt(): void
    {
        // Die Masken stammen von einer FRITZ!Box 6690: Smart Control 440 und Smart Energy 200.
        self::assertSame(['button.read', 'humidity.read'], (new FritzCapabilities())->unsupportedOf(3146016));
        self::assertSame(['microphone'], (new FritzCapabilities())->unsupportedOf(35712));
    }

    public function testOnlyTheUnitTypeMakesAnAlarmAWindowContact(): void
    {
        $capabilities = new FritzCapabilities();

        self::assertSame([Capability::WindowRead, Capability::BatteryRead], $capabilities->capabilitiesOf(8208, FritzCapabilities::WINDOW_CONTACT_UNIT));
        self::assertSame([], $capabilities->unsupportedOf(8208, FritzCapabilities::WINDOW_CONTACT_UNIT));
        // Ein anderer Alarmmelder bleibt, was er war.
        self::assertSame([], $capabilities->capabilitiesOf(8208, 515));
        self::assertSame(['alarm.read'], $capabilities->unsupportedOf(8208, 515));
    }

    public function testAnUnknownBitIsNeitherCapabilityNorNote(): void
    {
        self::assertSame([], (new FritzCapabilities())->capabilitiesOf(1 << 22));
        self::assertSame([], (new FritzCapabilities())->unsupportedOf(1 << 22));
    }
}
