<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\DailyStatistic;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\PropertyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\Aggregation;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Bestandsseite.
 *
 * Die Warnung über die stehengebliebene Verdichtung ist ihr Daseinsgrund. Ohne sie
 * merkt niemand, dass der Verbraucher steht — bis die Rohdaten abgelaufen sind.
 */
final class DataStockControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private const string DAY = '2026-03-10';

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('bestand-betrachter@example.org'));

        $client->request('GET', '/bestand');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/bestand');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testItShowsHowManyValuesLieThereAndSince(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->write($device, 3);

        $crawler = $client->request('GET', '/bestand');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertSame('3', $crawler->filter('.metric')->first()->text());
        // Ältester und jüngster Messwert stehen mit Datum da, nicht als „vor drei Tagen".
        self::assertStringContainsString('10.03.2026', $crawler->filter('.detail-rows')->text());
    }

    public function testAnObjectWithoutValuesSaysSoInsteadOfShowingNothing(): void
    {
        $client = $this->administratorClient();
        $this->device();

        $crawler = $client->request('GET', '/bestand');

        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testAFreshAggregationRaisesNoWarning(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->write($device, 1);
        $this->service(Aggregation::class)->daily(
            $device->getConnection()->getProperty(),
            new \DateTimeImmutable(self::DAY),
        );

        $crawler = $client->request('GET', '/bestand');

        self::assertCount(0, $crawler->filter('.notice--warn'));
    }

    public function testAnAggregationOlderThanADayIsWarnedAbout(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $this->write($device, 1);
        $this->aggregatedThreeDaysAgo($device);

        $crawler = $client->request('GET', '/bestand');

        // Der Befund, der etwas kostet, wenn er ungesehen bleibt: Er steht oben und nicht
        // als Fußnote.
        self::assertCount(1, $crawler->filter('.notice--warn'));
        self::assertStringContainsString('Verbraucher', $crawler->filter('.notice--warn')->text());
    }

    public function testTheRetentionOfThePropertyIsNamedWithItsScope(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $property->setRetention('P2Y');
        $this->service(PropertyRepository::class)->save($property);

        $text = $client->request('GET', '/bestand')->text();

        self::assertStringContainsString('Zwei Jahre', $text);
        // Ohne diesen Satz hält man die Frist für einen Verlust der Auswertung.
        self::assertStringContainsString('nur für Rohdaten', $text);
    }

    public function testAnUnlimitedRetentionAnnouncesNoDeletion(): void
    {
        $client = $this->administratorClient();
        $device = $this->device();
        $property = $device->getConnection()->getProperty();
        $property->setRetention(Property::RETENTION_UNLIMITED);
        $this->service(PropertyRepository::class)->save($property);

        $text = $client->request('GET', '/bestand')->text();

        self::assertStringContainsString('die Aufbewahrung ist unbegrenzt', $text);
    }

    /**
     * Ein Tageswert, der drei Tage alt ist — die Verdichtung müsste seither dreimal
     * gelaufen sein.
     */
    private function aggregatedThreeDaysAgo(SmartHomeDevice $device): void
    {
        $manager = $this->service(EntityManagerInterface::class);

        $manager->persist(new DailyStatistic(
            new \DateTimeImmutable(self::DAY),
            new StatisticValues(1, '20.00'),
            Aggregation::VERSION,
            $this->service(ClockInterface::class)->now()->modify('-3 days'),
            $device,
        ));

        $manager->flush();
    }

    private function write(SmartHomeDevice $device, int $count): void
    {
        $measurements = [];

        for ($index = 0; $index < $count; ++$index) {
            $measurements[] = new Measurement(
                $device,
                new \DateTimeImmutable(\sprintf('%s %02d:00', self::DAY, 8 + $index), new \DateTimeZone('Europe/Berlin')),
                MeasurementMetric::Temperature,
                20.0,
            );
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
    }

    private function device(): SmartHomeDevice
    {
        $connection = new SmartHomeConnection(
            $this->createProperty('Haus'),
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        return $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('bestand-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
