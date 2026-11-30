<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\ForecastService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastRange;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Hochrechnung einer laufenden Periode.
 *
 * Alle anwendbaren Verfahren nebeneinander, und jedes, das nicht kann, mit seinem Grund.
 * Eine Zahl „damit die Spalte gefüllt ist" wäre erfunden — und eine erfundene Zahl in einer
 * Abrechnungssache ist das Erste, was jemand angreift.
 *
 * Ohne Stichtag entsteht kein Zwischenstand. Ohne ihn ließe sich nicht sagen, welchen
 * Teil der Periode der Wert abdeckt.
 */
final class ForecastServiceTest extends KernelTestCase
{
    use CreatesStructure;

    private Unit $unitEntity;

    private Room $room;

    public function testTheApplicableMethodsStandSideBySideAndTheOthersGiveTheirReason(): void
    {
        $period = $this->prepare();

        $overview = $this->forecasts()->forPeriod($period);

        self::assertEqualsCanonicalizing(
            ['linear', 'daily_average', 'previous_year'],
            array_map(static fn (Forecast $forecast): string => $forecast->method, $overview->unit->forecasts),
        );
        self::assertSame(
            ['seasonal' => 'forecast.refused.no_weather', 'weather_adjusted' => 'forecast.refused.no_weather_or_history'],
            $overview->unit->refusals,
        );
        self::assertFalse($overview->hasWeather);
    }

    public function testWithDegreeDaysTheWeatherMethodsJoinIn(): void
    {
        // Den Gradtaganteil liefert sonst die Wetterreihe des Objekts; hier wird er
        // vorgegeben, damit beide Wetterverfahren rechnen.
        $period = $this->prepare();

        $overview = $this->forecasts()->forPeriod($period, 0.5);

        self::assertTrue($overview->hasWeather);
        self::assertSame([], $overview->unit->refusals);
        self::assertCount(5, $overview->unit->forecasts);
    }

    public function testTwoDevicesInOneRoomAddUpToOneInterimReading(): void
    {
        // Zwei Geräte in einem Raum: Wer nur eines liest, rechnet den halben Raum hoch.
        $period = $this->prepare();
        $second = $this->device('21956341', $this->room);
        $this->reading($second, $period, '300', '2024-03-01');

        $range = $this->forecasts()->forRoom($period, $this->room);

        // 800 Einheiten bis zum früheren der beiden Stichtage, also nach fünfzig Tagen —
        // linear macht das 1600 auf die ganze Periode.
        self::assertNotNull($range);
        self::assertSame('1600.000', $this->valueOf($range, 'linear'));
    }

    public function testAReadingWithoutADateIsNoInterimReading(): void
    {
        $period = $this->prepare(null);

        $overview = $this->forecasts()->forPeriod($period);

        self::assertSame(
            ['previous_year'],
            array_map(static fn (Forecast $forecast): string => $forecast->method, $overview->unit->forecasts),
        );
    }

    public function testAWaterMeterIsNoBasisForTheHeatingForecast(): void
    {
        // Kubikmeter und Verbrauchseinheiten sind zwei Größen. Sie in eine Hochrechnung zu
        // ziehen ergäbe eine Zahl ohne Bedeutung.
        $period = $this->prepare();
        $water = $this->device('W-1', $this->room, MeterKind::HotWaterMeter);
        $this->reading($water, $period, '8.375', '2024-02-19');

        $range = $this->forecasts()->forRoom($period, $this->room);

        self::assertNotNull($range);
        self::assertSame('1000.000', $this->valueOf($range, 'linear'));
    }

    public function testARoomOfAnotherUnitHasNoRange(): void
    {
        $period = $this->prepare();
        $foreign = $this->createRoom($this->createUnit($this->unitEntity->getProperty(), 'Zweite Wohnung'), 'Küche');

        self::assertNull($this->forecasts()->forRoom($period, $foreign));
    }

    public function testTheRunningPeriodIsNotItsOwnHistory(): void
    {
        // Sonst schriebe der Vorperiodenvergleich den Zwischenstand als Jahreswert fort.
        $period = $this->prepare();

        $overview = $this->forecasts()->forPeriod($period);

        self::assertSame('200.000', $this->valueOf($overview->unit, 'previous_year'));
    }

    /**
     * Der Wert eines bestimmten Verfahrens — die Reihenfolge in der Spannweite ist die der
     * eingesammelten Dienste und nichts, worauf sich eine Prüfung stützen sollte.
     */
    private function valueOf(ForecastRange $range, string $method): ?string
    {
        foreach ($range->forecasts as $forecast) {
            if ($forecast->method === $method) {
                return $forecast->value->amount;
            }
        }

        return null;
    }

    /**
     * Eine laufende Periode von hundert Tagen mit Zwischenstand und einer abgeschlossenen
     * Vorperiode.
     */
    private function prepare(?string $recordedOn = '2024-02-19'): BillingPeriod
    {
        self::bootKernel();
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $device = $this->device('11654649', $this->room);

        $this->reading($device, $this->period('2023', '2023-01-01', '2023-12-31'), '730');

        $running = $this->period('2024', '2024-01-01', '2024-04-09');
        $this->reading($device, $running, '500', $recordedOn);

        return $running;
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption, ?string $recordedOn = null): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $reading->setRecordedOn(null === $recordedOn ? null : new \DateTimeImmutable($recordedOn));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(string $number, Room $room, MeterKind $kind = MeterKind::HeatCostAllocator): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, $number, $kind);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function forecasts(): ForecastService
    {
        return $this->service(ForecastService::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
