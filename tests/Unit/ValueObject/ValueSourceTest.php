<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\ValueOrigin;
use App\ValueObject\ValueSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Herkunft eines Werts.
 *
 * Tragend ist die Korrektur: Sie überschreibt den ursprünglichen Wert nicht. Täte sie es,
 * ließe sich eine Korrektur später nicht mehr von einer Messung unterscheiden.
 */
#[CoversClass(ValueSource::class)]
final class ValueSourceTest extends TestCase
{
    public function testAMeasurementIsNoForecast(): void
    {
        self::assertFalse($this->source(ValueOrigin::Measured)->isForecast());
    }

    public function testAnExtrapolationIsAForecast(): void
    {
        self::assertTrue($this->source(ValueOrigin::Extrapolated)->isForecast());
    }

    public function testACorrectionKeepsTheOriginalValue(): void
    {
        $corrected = $this->source(ValueOrigin::Imported)->correctedTo('21.5');

        self::assertTrue($corrected->corrected);
        self::assertSame('21.5', $corrected->originalValue);
    }

    public function testASecondCorrectionKeepsTheFirstOriginal(): void
    {
        $corrected = $this->source(ValueOrigin::Imported)->correctedTo('21.5')->correctedTo('22.0');

        // Der erste Wert ist der, der wirklich ankam. Jede weitere Korrektur korrigiert
        // eine Korrektur — der Ursprung bleibt derselbe.
        self::assertSame('21.5', $corrected->originalValue);
    }

    public function testACorrectionKeepsOriginAndReference(): void
    {
        $source = $this->source(ValueOrigin::Imported);
        $corrected = $source->correctedTo('21.5');

        self::assertSame($source->origin, $corrected->origin);
        self::assertSame($source->reference, $corrected->reference);
        self::assertEquals($source->recordedAt, $corrected->recordedAt);
    }

    private function source(ValueOrigin $origin): ValueSource
    {
        return new ValueSource(
            $origin,
            'Abrechnung 2025, Seite 3',
            new \DateTimeImmutable('2026-01-15T10:00:00+00:00'),
        );
    }
}
