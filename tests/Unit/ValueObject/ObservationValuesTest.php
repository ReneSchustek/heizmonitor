<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\ObservationValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Zahlen eines Beobachtungstexts erscheinen in der Schreibweise des Lesers.
 */
#[CoversClass(ObservationValues::class)]
final class ObservationValuesTest extends TestCase
{
    public function testNumbersFollowTheLanguageOfTheReader(): void
    {
        $values = ['%room%' => 'Bad', '%measured%' => 21.0, '%drop%' => 2.5];

        self::assertSame(['%room%' => 'Bad', '%measured%' => '21,0', '%drop%' => '2,5'], ObservationValues::localized($values, 'de'));
        self::assertSame(['%room%' => 'Bad', '%measured%' => '21.0', '%drop%' => '2.5'], ObservationValues::localized($values, 'en'));
    }

    public function testStoredTextStaysAsItIs(): void
    {
        // Ältere Einträge tragen die Zahl schon als Text.
        self::assertSame(['%measured%' => '21,5'], ObservationValues::localized(['%measured%' => '21,5'], 'en'));
    }
}
