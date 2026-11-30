<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Message\RecordForecasts;
use App\MessageHandler\RecordForecastsHandler;
use App\Repository\BillingPeriodRepository;
use App\Repository\ForecastRecordRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Das Mitschreiben von Hand und in der Nacht.
 *
 * Ein übersprungener Prüfpunkt lässt sich nicht nachholen, sobald er überschritten ist —
 * der Zwischenstand von damals ist dann fort. Der Befehl ist der Weg, ihn am selben Tag
 * nachzuziehen, an dem die Anwendung stand.
 */
final class ForecastRecordCommandTest extends KernelTestCase
{
    use CreatesStructure;

    private Unit $unitEntity;

    public function testWithoutAPropertyTheRunSaysSoInsteadOfFailing(): void
    {
        self::bootKernel();

        $tester = $this->record();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testWithoutARunningPeriodNothingIsWritten(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        $tester = $this->record();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('0 Einträge', $tester->getDisplay());
    }

    public function testARunningPeriodWithAHistoryIsWrittenDown(): void
    {
        $this->prepare();

        $tester = $this->record();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Haus:', $tester->getDisplay());
        self::assertGreaterThan(0, $this->service(ForecastRecordRepository::class)->count([]));
    }

    public function testTheNightlyRunDoesTheSame(): void
    {
        $this->prepare();

        $this->service(RecordForecastsHandler::class)(new RecordForecasts());

        self::assertGreaterThan(0, $this->service(ForecastRecordRepository::class)->count([]));
    }

    public function testTheNightlyRunWithoutAnythingToWriteIsNoError(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        $this->service(RecordForecastsHandler::class)(new RecordForecasts());

        self::assertSame(0, $this->service(ForecastRecordRepository::class)->count([]));
    }

    /**
     * Eine Periode, die heute läuft, mit Zwischenstand und abgeschlossener Vorperiode.
     *
     * Die Uhr des Laufs ist die echte; die Periode wird deshalb um den heutigen Tag herum
     * gelegt statt umgekehrt.
     */
    private function prepare(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $this->unitEntity = $this->createUnit($property, 'Wohnung');
        $room = $this->createRoom($this->unitEntity, 'Wohnzimmer');

        $device = new MeterDevice($this->unitEntity, '11654649', MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        $today = new \DateTimeImmutable('today');
        $this->reading($device, $this->period('Vorjahr', $today->modify('-400 days'), $today->modify('-100 days')), '730', null);
        $running = $this->period('Laufend', $today->modify('-50 days'), $today->modify('+49 days'));
        $this->reading($device, $running, '500', $today);
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption, ?\DateTimeImmutable $recordedOn): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $reading->setRecordedOn($recordedOn);
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function period(string $name, \DateTimeImmutable $from, \DateTimeImmutable $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung '.$name, $from, $until);
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function record(): CommandTester
    {
        // Der bereits gestartete Kern und kein zweiter: Ein Neustart mitten im Lauf
        // verwürfe alles, was die Prüfung vorher am Container eingestellt hat.
        $kernel = self::$kernel;
        \assert($kernel instanceof KernelInterface);

        $tester = new CommandTester((new Application($kernel))->find('app:forecast:record'));
        $tester->execute([]);

        return $tester;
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
