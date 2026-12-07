<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Entity\Property;
use App\ValueObject\PropertyDay;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Welcher Tag am Ort eines Objekts schon zu Ende ist.
 */
#[CoversClass(PropertyDay::class)]
final class PropertyDayTest extends TestCase
{
    #[DataProvider('places')]
    public function testYesterdayIsOverWhereTheBuildingStands(string $timezone, string $expected): void
    {
        // Der Zeitpunkt des nächtlichen Laufs. In New York ist der 9. März dann noch nicht zu Ende.
        $run = new \DateTimeImmutable('2026-03-10 02:15:00', new \DateTimeZone('UTC'));
        $property = new Property('Haus', $timezone, 'EUR', $run);

        self::assertSame($expected, PropertyDay::yesterday($property, $run)->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function places(): iterable
    {
        yield 'östlich von Greenwich' => ['Europe/Berlin', '2026-03-09'];
        yield 'westlich von Greenwich' => ['America/New_York', '2026-03-08'];
    }
}
