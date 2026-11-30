<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Enum\PeriodPreset;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\AnalysisPeriods;
use App\Service\DashboardOverview;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\QueryCounter;
use App\ValueObject\AnalysisPeriod;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Der Überblick der Startseite.
 *
 * Die meistbesuchte Seite der Anwendung darf nicht mit jedem Raum teurer werden. Eine
 * Abfrage je Raum fällt bei drei Räumen niemandem auf und macht die Seite bei zwanzig
 * unbrauchbar. Geprüft wird deshalb die Zahl der Anweisungen und nicht die gefühlte
 * Geschwindigkeit.
 */
final class DashboardOverviewTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAsksTheDatabaseTheSameNumberOfTimesForThreeRoomsAsForTwelve(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->connect($property);

        foreach (['Wohnzimmer', 'Küche', 'Bad'] as $name) {
            $this->createRoom($unit, $name);
        }

        // Ein Lauf zum Aufwärmen: Der erste holt Metadaten, die jeder weitere schon hat.
        $this->overview()->of($property, $this->period($property));

        $counter = $this->service(QueryCounter::class);
        $counter->reset();
        $this->overview()->of($property, $this->period($property));
        $withThree = $counter->total();

        foreach (['Flur', 'Schlafzimmer', 'Büro', 'Kammer', 'Gast', 'Keller', 'Diele', 'Werkstatt', 'Balkon'] as $name) {
            $this->createRoom($unit, $name);
        }

        $counter->reset();
        $this->overview()->of($property, $this->period($property));

        self::assertSame($withThree, $counter->total());
    }

    public function testWithoutMeasurementsThereIsNoNumberAndNoZero(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $this->createRoom($this->createUnit($property, 'Wohnung'), 'Bad');

        $summary = $this->overview()->of($property, $this->period($property));

        foreach ($summary->metrics as $metric) {
            self::assertFalse($metric->isKnown(), \sprintf('Kennzahl "%s" hat einen Wert ohne Grundlage.', $metric->label));
        }
    }

    public function testWithoutWeatherThereIsNoScatter(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $this->createRoom($this->createUnit($property, 'Wohnung'), 'Bad');

        $summary = $this->overview()->of($property, $this->period($property));

        self::assertFalse($summary->hasWeather);
        self::assertTrue($summary->scatter->isEmpty());
    }

    public function testGivesEveryRoomItsOwnCourseEvenWithoutValues(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $this->createRoom($unit, 'Bad');
        $this->createRoom($unit, 'Küche');

        $summary = $this->overview()->of($property, $this->period($property));

        // Ein Raum ohne Werte fehlt nicht, er sagt es — eine leere Fläche wäre keine
        // Auskunft darüber, dass dort nichts gemessen wurde.
        self::assertCount(2, $summary->courses);
        self::assertTrue($summary->courses[0]->isEmpty());
    }

    private function period(Property $property): AnalysisPeriod
    {
        return $this->service(AnalysisPeriods::class)->of($property, PeriodPreset::Last7Days);
    }

    private function overview(): DashboardOverview
    {
        return $this->service(DashboardOverview::class);
    }

    private function connect(Property $property): void
    {
        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null]);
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
