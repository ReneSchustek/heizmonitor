<?php

declare(strict_types=1);

namespace App\Tests\Unit\Port;

use App\Enum\Capability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Fähigkeiten, über die ein Gerät angesprochen wird.
 *
 * Lesen und Schreiben sind getrennte Fähigkeiten, und nur das Schreiben greift in die Wohnung
 * ein. Die Namen sind fachlich und nennen keinen Hersteller.
 */
#[CoversClass(Capability::class)]
final class CapabilityTest extends TestCase
{
    public function testWritingCapabilitiesChangeSomething(): void
    {
        self::assertTrue(Capability::TemperatureWrite->changesSomething());
        self::assertTrue(Capability::SwitchWrite->changesSomething());
    }

    public function testReadingCapabilitiesDoNot(): void
    {
        self::assertFalse(Capability::TemperatureRead->changesSomething());
        self::assertFalse(Capability::BatteryRead->changesSomething());
    }

    public function testReadingTheSetpointIsNoChange(): void
    {
        // `temperature.target` liest die eingestellte Solltemperatur. Gesetzt wird sie mit
        // `temperature.write` — die Namen liegen dicht beieinander, die Wirkung nicht.
        self::assertFalse(Capability::TemperatureTarget->changesSomething());
    }

    public function testTheLabelIsDerivedAndNotKeptTwice(): void
    {
        self::assertSame('capability.temperature.read', Capability::TemperatureRead->label());
    }

    public function testNoCapabilityNamesAVendor(): void
    {
        foreach (Capability::cases() as $capability) {
            // Die Namen sind fachlich. Ein Herstellerbegriff hier stünde in jeder
            // Auswertung, in jedem Export und in der Datenbank.
            self::assertMatchesRegularExpression('/^[a-z]+\.[a-z]+$/', $capability->value);
        }
    }
}
