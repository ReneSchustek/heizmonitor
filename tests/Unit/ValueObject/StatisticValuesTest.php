<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\StatisticValues;
use PHPUnit\Framework\TestCase;

/**
 * Die verdichteten Kennzahlen.
 *
 * Was nicht gemessen wurde, bleibt leer. Ein Gerät ohne Ventilrückmeldung hat keine
 * mittlere Ventilöffnung, auch keine Null, die ein geschlossenes Ventil behauptete. Die
 * Kennzahlen liegen als Dezimalzeichenkette in der Datenbank; erst hier werden sie zur Zahl.
 */
final class StatisticValuesTest extends TestCase
{
    public function testTheStoredDecimalsBecomeNumbers(): void
    {
        $values = new StatisticValues(
            samples: 288,
            temperatureAverage: '20.50',
            temperatureMedian: '20.00',
            targetAverage: '21.00',
            valveAverage: '42.50',
        );

        self::assertSame(288, $values->samples);
        self::assertEqualsWithDelta(20.5, $values->temperature(), 0.001);
        self::assertEqualsWithDelta(20.0, $values->median(), 0.001);
        self::assertEqualsWithDelta(21.0, $values->target(), 0.001);
        self::assertEqualsWithDelta(42.5, $values->valve(), 0.001);
    }

    public function testWhatWasNotMeasuredStaysEmptyInsteadOfBecomingZero(): void
    {
        $values = new StatisticValues(samples: 12);

        // Eine Null wäre eine Aussage: „Das Ventil war zu." Ein leerer Wert ist die
        // ehrliche Auskunft, dass das Gerät nichts dazu meldet.
        self::assertNull($values->temperature());
        self::assertNull($values->median());
        self::assertNull($values->target());
        self::assertNull($values->valve());
    }

    public function testTheNumberOfSamplesIsAlwaysThere(): void
    {
        // Die einzige Größe ohne `null`: Ohne sie ließe sich ein Mittel aus zwölf Punkten
        // nicht von einem aus 288 unterscheiden.
        self::assertSame(0, (new StatisticValues())->samples);
        self::assertSame(0, (new StatisticValues())->minutesAboveTarget);
        self::assertSame(0, (new StatisticValues())->minutesBelowTarget);
    }
}
