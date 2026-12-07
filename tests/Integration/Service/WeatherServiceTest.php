<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\Integration\Fake\FakeWeatherProvider;
use App\Port\Exception\NotReachableException;
use App\Repository\BillingPeriodRepository;
use App\Repository\PropertyRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Service\DegreeDays;
use App\Service\WeatherService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\RecordingLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Abruf und Ablage der Wetterdaten.
 *
 * Ein Tag wird genau einmal geführt. Ein zweiter Abruf ersetzt den Wert und vermerkt
 * das; zwei Sätze über denselben Tag ergäben in jeder Summe die doppelte Kälte.
 *
 * Ein ausgefallener Wetterdienst beeinträchtigt nichts weiter. Er wird protokolliert —
 * ohne die Koordinaten, denn die sind eine Anschrift.
 */
final class WeatherServiceTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Unit $unitEntity;

    public function testTheDaysOfARangeAreStored(): void
    {
        $this->prepare();

        $written = $this->weather('2026-01-15')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10'));

        self::assertSame(10, $written);
        self::assertSame(10, $this->measurements()->countFor($this->property));
    }

    public function testASecondFetchReplacesInsteadOfDuplicating(): void
    {
        $this->prepare();
        $this->weather('2026-01-15')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10'));

        $this->weather('2026-01-16')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10'));

        self::assertSame(10, $this->measurements()->countFor($this->property));
        self::assertTrue($this->measurements()->findDay($this->property, $this->day('2026-01-01'))?->wasReplaced());
    }

    public function testTheDegreeDaysAreStoredWithTheirLimits(): void
    {
        $this->prepare();
        $this->weather('2026-01-15')->fetch($this->property, $this->day('2026-01-10'), $this->day('2026-01-10'));

        $day = $this->measurements()->findDay($this->property, $this->day('2026-01-10'));

        self::assertNotNull($day);
        self::assertSame(15.0, $day->getHeatingLimit());
        self::assertSame(20.0, $day->getReference());
        self::assertSame(DegreeDays::of($day->getMean(), 15.0, 20.0), $day->getDegreeDays());
    }

    public function testWithoutCoordinatesNothingIsFetched(): void
    {
        $this->prepare(withLocation: false);

        self::assertSame(0, $this->weather('2026-01-15')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10')));
        self::assertSame(0, $this->measurements()->countFor($this->property));
    }

    public function testAnOutageIsReportedWithoutTheCoordinates(): void
    {
        $this->prepare();
        $provider = $this->fakeProvider();
        $provider->failWith(new NotReachableException('Kein Netz.', ['provider' => 'Attrappe Wetter']));
        $logger = new RecordingLogger();

        $written = $this->weather('2026-01-15', $logger)->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10'));

        self::assertSame(-1, $written);
        self::assertSame(0, $this->measurements()->countFor($this->property));
        self::assertStringNotContainsString('52.52', $logger->everythingWritten());
        self::assertStringNotContainsString('13.405', $logger->everythingWritten());
        $provider->failWith(null);
    }

    public function testTheSummaryOfAPeriodCarriesItsCoverage(): void
    {
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');
        $this->weather('2026-02-01')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-20'));

        $summary = $this->weather('2026-02-01')->forPeriod($period);

        self::assertCount(20, $summary->days);
        self::assertSame(31, $summary->expectedDays);
        self::assertFalse($summary->isComplete());
        self::assertEqualsWithDelta(64.5, $summary->coverage(), 0.1);
        self::assertNotNull($summary->coldestDay());
        self::assertNotNull($summary->warmestDay());
    }

    public function testTheShareNeedsBothRangesComplete(): void
    {
        // Ein Anteil aus einer halben Reihe sähe genauso überzeugend aus wie ein
        // belastbarer.
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');
        $this->weather('2026-02-01')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-20'));

        self::assertNull($this->weather('2026-02-01')->degreeDayShare($period, $this->day('2026-01-20')));
    }

    public function testACompleteSeriesGivesTheShare(): void
    {
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');
        $this->weather('2026-02-01')->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-31'));

        $share = $this->weather('2026-02-01')->degreeDayShare($period, $this->day('2026-01-20'));

        self::assertNotNull($share);
        self::assertGreaterThan(0.0, $share);
        self::assertLessThan(1.0, $share);
    }

    public function testARunningPeriodTakesTheCourseOfThePreviousYear(): void
    {
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');
        $weather = $this->weather('2026-01-11');
        $weather->fetch($this->property, $this->day('2025-01-01'), $this->day('2025-01-31'));

        $share = $weather->degreeDayShare($period, $this->day('2026-01-10'));

        self::assertNotNull($share);
        self::assertLessThan(1.0, $share);
    }

    public function testTheRatioJoinsMeasuredDaysAndThePreviousYear(): void
    {
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');
        $before = $this->period('2025-01-01', '2025-01-31');
        $weather = $this->weather('2026-01-11');
        $weather->fetch($this->property, $this->day('2025-01-01'), $this->day('2025-01-31'));

        self::assertNull($weather->weatherRatio($period, $before));

        $weather->fetch($this->property, $this->day('2026-01-01'), $this->day('2026-01-10'));

        self::assertGreaterThan(0.0, $weather->weatherRatio($period, $before));
    }

    public function testWithoutAKeyDayThereIsNoShare(): void
    {
        $this->prepare();
        $period = $this->period('2026-01-01', '2026-01-31');

        self::assertNull($this->weather('2026-02-01')->degreeDayShare($period, null));
    }

    private function prepare(bool $withLocation = true): void
    {
        self::bootKernel();
        $this->property = $this->createProperty('Haus');

        if ($withLocation) {
            $this->property->setLatitude('52.520000');
            $this->property->setLongitude('13.405000');
            $this->service(PropertyRepository::class)->save($this->property);
        }

        $this->unitEntity = $this->createUnit($this->property, 'Wohnung');
    }

    private function period(string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung', $this->day($from), $this->day($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function weather(string $today, ?RecordingLogger $logger = null): WeatherService
    {
        return new WeatherService(
            $this->fakeProvider(),
            $this->measurements(),
            $this->service(DegreeDays::class),
            new MockClock($today.' 02:00:00'),
            $logger ?? new RecordingLogger(),
        );
    }

    private function fakeProvider(): FakeWeatherProvider
    {
        return $this->service(FakeWeatherProvider::class);
    }

    private function measurements(): WeatherMeasurementRepository
    {
        return $this->service(WeatherMeasurementRepository::class);
    }

    private function day(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
