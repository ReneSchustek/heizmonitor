<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\ApiCursor;
use App\ValueObject\ApiFilter;
use App\ValueObject\ApiPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Zeiger, Filter und Seite der Schnittstelle.
 *
 * Was sich nicht lesen lässt, ist der Anfang und kein Fehler. Ein Zeiger aus einem alten
 * Lesezeichen soll etwas liefern; eine Fehlerseite an dieser Stelle bricht jede Blätterung,
 * die einmal unterbrochen wurde.
 *
 * Die Obergrenze lässt sich nicht anheben. Ohne sie holte ein einziger Aufruf die ganze
 * Messreihe, und der Zeiger wäre eine Zierde.
 */
#[CoversClass(ApiCursor::class)]
#[CoversClass(ApiFilter::class)]
#[CoversClass(ApiPage::class)]
final class ApiPagingTest extends TestCase
{
    public function testACursorSurvivesTheTripThroughTheAddressLine(): void
    {
        $cursor = ApiCursor::after(new \DateTimeImmutable('2026-03-10 08:15:00', new \DateTimeZone('UTC')), 4711);

        $read = ApiCursor::decode($cursor->encode());

        self::assertInstanceOf(ApiCursor::class, $read);
        self::assertSame(4711, $read->id);
        self::assertSame('2026-03-10T08:15:00+00:00', $read->moment?->format(\DATE_ATOM));
    }

    public function testACursorOverIdentifiersCarriesNoMoment(): void
    {
        $read = ApiCursor::decode(ApiCursor::afterId(12)->encode());

        self::assertInstanceOf(ApiCursor::class, $read);
        self::assertSame(12, $read->id);
        self::assertNull($read->moment);
    }

    public function testTheEncodedCursorNeedsNoEscaping(): void
    {
        // Er steht in einer Adresszeile: Ein Schrägstrich oder ein Gleichheitszeichen darin
        // wären dort ein zweites Problem.
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', ApiCursor::afterId(999999)->encode());
    }

    public function testGarbageIsTheBeginningAndNotAFailure(): void
    {
        self::assertNull(ApiCursor::decode(null));
        self::assertNull(ApiCursor::decode(''));
        self::assertNull(ApiCursor::decode('kein-zeiger'));
        self::assertNull(ApiCursor::decode(base64_encode('{"kein":"zeiger"}')));
        self::assertNull(ApiCursor::decode(base64_encode('{ohne JSON')));
        // Was gar kein Base64 ist, endet ebenso am Anfang.
        self::assertNull(ApiCursor::decode('***'));
    }

    public function testACursorWithAnUnreadableMomentStillCarriesItsIdentifier(): void
    {
        $read = ApiCursor::decode(base64_encode('{"i":5,"t":"gestern"}'));

        self::assertInstanceOf(ApiCursor::class, $read);
        self::assertSame(5, $read->id);
        self::assertNull($read->moment);
    }

    public function testTheFilterReadsWhatItCanAndIgnoresTheRest(): void
    {
        $filter = ApiFilter::fromQuery([
            'from' => '2026-03-01T00:00:00+01:00',
            'until' => 'irgendwann',
            'room' => '7',
            'device' => '0',
            'metric' => 'temperature',
            'property' => '3',
            'limit' => '25',
        ]);

        self::assertSame('2026-02-28T23:00:00+00:00', $filter->from?->format(\DATE_ATOM));
        self::assertNull($filter->until);
        self::assertSame(7, $filter->room);
        // Eine Null ist keine Kennung — sie käme aus einem leeren Feld.
        self::assertNull($filter->device);
        self::assertSame('temperature', $filter->metric);
        self::assertSame(3, $filter->property);
        self::assertSame(25, $filter->limit);
    }

    public function testAMomentIsReadStrictly(): void
    {
        // Der Konstruktor von DateTimeImmutable nähme auch „now" oder „+10 years" an — ein
        // Aufrufer bestimmte damit Zeiträume, die niemand dokumentiert hat.
        self::assertNull(ApiFilter::fromQuery(['from' => 'now'])->from);
        self::assertNull(ApiFilter::fromQuery(['from' => '+10 years'])->from);
        self::assertNull(ApiFilter::fromQuery(['from' => '2026-02-31T00:00:00+00:00'])->from);
        self::assertSame('2026-03-01T12:00:00+00:00', ApiFilter::fromQuery(['from' => '2026-03-01T12:00:00Z'])->from?->format(\DATE_ATOM));
    }

    public function testTheLimitHasAFloorADefaultAndACeiling(): void
    {
        self::assertSame(ApiFilter::DEFAULT_LIMIT, ApiFilter::fromQuery([])->limit);
        self::assertSame(ApiFilter::DEFAULT_LIMIT, ApiFilter::fromQuery(['limit' => 'viele'])->limit);
        self::assertSame(1, ApiFilter::fromQuery(['limit' => '0'])->limit);
        self::assertSame(ApiFilter::MAXIMUM_LIMIT, ApiFilter::fromQuery(['limit' => '100000'])->limit);
    }

    public function testAFilterCanBeMovedToAnotherCursorWithoutLosingTheRest(): void
    {
        $filter = ApiFilter::fromQuery(['room' => '7', 'limit' => '5']);

        $moved = $filter->from(ApiCursor::afterId(99));

        self::assertSame(7, $moved->room);
        self::assertSame(5, $moved->limit);
        self::assertSame(99, $moved->cursor?->id);
    }

    public function testAnEmptyMetricIsNoFilter(): void
    {
        self::assertNull(ApiFilter::fromQuery(['metric' => ''])->metric);
    }

    public function testAPageWithoutANextPointerSaysSo(): void
    {
        $page = new ApiPage([['id' => 1]]);

        self::assertSame(['data' => [['id' => 1]], 'next' => null], $page->toArray());
    }
}
