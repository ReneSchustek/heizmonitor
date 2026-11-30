<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Property;
use App\Integration\Fake\FakeWeatherProvider;
use App\Message\FetchWeather;
use App\MessageHandler\FetchWeatherHandler;
use App\Port\Exception\NotReachableException;
use App\Repository\PropertyRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Das Nachladen historischer Tage und der nächtliche Lauf.
 *
 * Ohne Nachladen kein Vorjahresvergleich. Wer die Anwendung im Februar einrichtet, hätte
 * sonst erst ein Jahr später eine Vergleichsreihe.
 *
 * Ein ausgefallener Wetterdienst beeinträchtigt nichts weiter. Der Lauf meldet den
 * Fehlschlag und lässt die übrigen Objekte nicht aus.
 */
final class WeatherFetchCommandTest extends KernelTestCase
{
    use CreatesStructure;

    public function testWithoutAPropertyTheRunSaysSoInsteadOfFailing(): void
    {
        self::bootKernel();

        $tester = $this->fetch();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Objekt', $tester->getDisplay());
    }

    public function testWithoutCoordinatesNothingIsFetched(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        $tester = $this->fetch(['--from' => '2026-01-01', '--to' => '2026-01-05']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('kein Ort hinterlegt', $tester->getDisplay());
        self::assertSame(0, $this->measurements()->count([]));
    }

    public function testAHistoricRangeIsLoaded(): void
    {
        self::bootKernel();
        $this->located();

        $tester = $this->fetch(['--from' => '2025-01-01', '--to' => '2025-01-31']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('31 Tage', $tester->getDisplay());
        self::assertSame(31, $this->measurements()->count([]));
    }

    public function testAnUnreadableDayIsRefused(): void
    {
        self::bootKernel();
        $this->located();

        $this->expectException(\InvalidArgumentException::class);

        $this->fetch(['--from' => '01.01.2025']);
    }

    public function testASingleDayNeedsOnlyOneBound(): void
    {
        self::bootKernel();
        $this->located();

        $this->fetch(['--from' => '2025-01-01']);

        self::assertSame(1, $this->measurements()->count([]));
    }

    public function testAReversedRangeIsRefused(): void
    {
        self::bootKernel();
        $this->located();

        $tester = $this->fetch(['--from' => '2025-02-01', '--to' => '2025-01-01']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame(0, $this->measurements()->count([]));
    }

    public function testAnOutageIsReportedAndDoesNotStopTheRun(): void
    {
        self::bootKernel();
        $this->located();
        $provider = $this->service(FakeWeatherProvider::class);
        $provider->failWith(new NotReachableException('Kein Netz.'));

        $tester = $this->fetch(['--from' => '2025-01-01', '--to' => '2025-01-05']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('nicht geantwortet', $tester->getDisplay());
        $provider->failWith(null);
    }

    public function testTheNightlyRunFetchesYesterday(): void
    {
        self::bootKernel();
        $this->located();

        $this->service(FetchWeatherHandler::class)(new FetchWeather());

        self::assertSame(1, $this->measurements()->count([]));
    }

    public function testTheNightlyRunSkipsPropertiesWithoutALocation(): void
    {
        self::bootKernel();
        $this->createProperty('Haus');

        $this->service(FetchWeatherHandler::class)(new FetchWeather());

        self::assertSame(0, $this->measurements()->count([]));
    }

    private function located(): Property
    {
        $property = $this->createProperty('Haus');
        $property->setLatitude('52.520000');
        $property->setLongitude('13.405000');
        $this->service(PropertyRepository::class)->save($property);

        return $property;
    }

    /**
     * @param array<string, string> $input
     */
    private function fetch(array $input = []): CommandTester
    {
        // Der bereits gestartete Kern und kein zweiter: Ein Neustart mitten im Lauf
        // verwürfe alles, was die Prüfung vorher am Container eingestellt hat.
        $kernel = self::$kernel;
        \assert($kernel instanceof KernelInterface);

        $tester = new CommandTester((new Application($kernel))->find('app:weather:fetch'));
        $tester->execute($input);

        return $tester;
    }

    private function measurements(): WeatherMeasurementRepository
    {
        return $this->service(WeatherMeasurementRepository::class);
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
