<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\TargetTemperatureCalculator;
use App\ValueObject\TemperatureRange;
use PHPUnit\Framework\TestCase;

/**
 * Der Rechenteil der Steuerung.
 *
 * Der erste Test hält die Hauptregel fest: Eine Änderung um einen Betrag bezieht sich auf den
 * jeweiligen aktuellen Wert, nicht auf einen gemeinsamen. Ein Vorzeichenfehler an dieser
 * Stelle heizt tagelang, und deshalb ist hier jeder Fall einzeln aufgeschrieben.
 */
final class TargetTemperatureCalculatorTest extends TestCase
{
    public function testARelativeChangeKeepsTheDifferencesBetweenTheRooms(): void
    {
        $calculator = new TargetTemperatureCalculator();
        $range = $this->thermostat();

        // Wohnzimmer 21, Küche 19, Bad 22 werden bei „+1 °C" zu 22, 20 und 23 — und nicht
        // alle auf denselben Wert.
        self::assertEqualsWithDelta(22.0, $calculator->relative(21.0, 1.0, $range)->value, 0.001);
        self::assertEqualsWithDelta(20.0, $calculator->relative(19.0, 1.0, $range)->value, 0.001);
        self::assertEqualsWithDelta(23.0, $calculator->relative(22.0, 1.0, $range)->value, 0.001);
    }

    public function testALoweringSubtracts(): void
    {
        $calculator = new TargetTemperatureCalculator();

        // Das Vorzeichen: „minus zwei" senkt.
        self::assertEqualsWithDelta(19.0, $calculator->relative(21.0, -2.0, $this->thermostat())->value, 0.001);
        self::assertEqualsWithDelta(20.5, $calculator->relative(21.0, -0.5, $this->thermostat())->value, 0.001);
    }

    public function testHalfDegreeStepsStayOnTheGrid(): void
    {
        $calculator = new TargetTemperatureCalculator();

        $planned = $calculator->relative(21.0, 0.5, $this->thermostat());

        self::assertEqualsWithDelta(21.5, $planned->value, 0.001);
        self::assertFalse($planned->snapped);
        self::assertFalse($planned->limited);
    }

    public function testTheUpperLimitIsShownAndNotSilentlySwallowed(): void
    {
        $calculator = new TargetTemperatureCalculator();

        $planned = $calculator->relative(28.0, 1.0, $this->thermostat());

        // „Bleibt 28 °C (Höchstwert)" — kein stiller Abbruch, keine stille Rundung.
        self::assertEqualsWithDelta(28.0, $planned->value, 0.001);
        self::assertTrue($planned->limited);
        self::assertFalse($planned->changes(28.0));
    }

    public function testTheLowerLimitIsShownAsWell(): void
    {
        $calculator = new TargetTemperatureCalculator();

        $planned = $calculator->relative(8.5, -2.0, $this->thermostat());

        self::assertEqualsWithDelta(8.0, $planned->value, 0.001);
        self::assertTrue($planned->limited);
        self::assertTrue($planned->changes(8.5));
    }

    public function testAValueBetweenTwoStepsIsPutOnTheGridAndSaidSo(): void
    {
        $calculator = new TargetTemperatureCalculator();

        // Ein Gerät, das bei 21,3 steht, kommt bei „+0,5" auf 21,8 — das nimmt es nicht an.
        $planned = $calculator->relative(21.3, 0.5, $this->thermostat());

        self::assertEqualsWithDelta(22.0, $planned->value, 0.001);
        self::assertTrue($planned->snapped);
    }

    public function testAnAbsoluteValueIsTakenOrRefusedButNeverRounded(): void
    {
        $calculator = new TargetTemperatureCalculator();

        $taken = $calculator->absolute(19.5, $this->thermostat());

        self::assertNotNull($taken);
        self::assertEqualsWithDelta(19.5, $taken->value, 0.001);
        self::assertFalse($taken->limited);

        // Wer 30 Grad verlangt, hat sich vertan — daraus 28 zu machen, verbirgt den Fehler.
        self::assertNull($calculator->absolute(30.0, $this->thermostat()));
        self::assertNull($calculator->absolute(21.3, $this->thermostat()));
    }

    public function testADeviceWithoutAStepTakesEveryValueInItsRange(): void
    {
        $calculator = new TargetTemperatureCalculator();
        $stepless = new TemperatureRange(5.0, 30.0, 0.0);

        $planned = $calculator->relative(21.37, 0.13, $stepless);

        self::assertEqualsWithDelta(21.5, $planned->value, 0.001);
        self::assertFalse($planned->snapped);
    }

    public function testAChangeOfNothingChangesNothing(): void
    {
        $calculator = new TargetTemperatureCalculator();

        $planned = $calculator->relative(21.0, 0.0, $this->thermostat());

        self::assertEqualsWithDelta(21.0, $planned->value, 0.001);
        self::assertFalse($planned->changes(21.0));
    }

    private function thermostat(): TemperatureRange
    {
        return new TemperatureRange(8.0, 28.0, 0.5);
    }
}
