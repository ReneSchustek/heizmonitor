<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Measurement;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\MeasurementMetric;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\MeasurementRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingIntervals;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Heizzeiten in der Oberfläche.
 *
 * Zwei Zusagen tragen: Die Tagessumme stimmt mit den einzelnen Intervallen überein, und
 * jedes Intervall nennt die Stufe, auf die sich die Erkennung gestützt hat.
 */
final class HeatingControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private const string DAY = '2026-03-10';

    public function testAViewerMayReadTheAnalysis(): void
    {
        $client = $this->signedIn();

        $client->request('GET', '/heizzeiten');

        // Auswertungen liest auch ein Betrachter — sie sind der Zweck der Anwendung.
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = $this->signedIn();

        $crawler = $client->request('GET', '/heizzeiten');

        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testARoomWithoutIntervalsSaysSoInsteadOfShowingAnEmptyBar(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $text = $client->request('GET', '/heizzeiten?tag='.self::DAY)->text();

        self::assertStringContainsString('Wohnzimmer', $text);
        self::assertStringContainsString('nicht geheizt', $text);
    }

    public function testAnIntervalIsShownWithDurationTargetAndStage(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->heat($device, '08:00', 4);

        $crawler = $client->request('GET', '/heizzeiten?tag='.self::DAY);
        $text = $crawler->text();

        self::assertStringContainsString('Ventilstellung', $text);
        self::assertStringContainsString('21,0', $text);
        // Vier Punkte im Fünf-Minuten-Takt: offen beim zweiten und dritten, zu beim
        // letzten — zehn Minuten.
        self::assertStringContainsString('0 h 10 min', $text);
        self::assertCount(1, $crawler->filter('.timeline__bar'));
    }

    public function testTheDayTotalMatchesTheSumOfTheIntervals(): void
    {
        $client = $this->signedIn();
        $device = $this->deviceInRoom('Wohnzimmer');
        $this->heat($device, '08:00', 4);
        $this->heat($device, '12:00', 6);

        $text = $client->request('GET', '/heizzeiten?tag='.self::DAY)->filter('.metric')->text();

        // Zehn Minuten und zwanzig Minuten ergeben dreißig — die Summe steht groß über
        // der Liste und ist die Summe der Einzelintervalle.
        self::assertSame('0 h 30 min', $text);
    }

    public function testTheDayCanBeSteppedThrough(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $crawler = $client->request('GET', '/heizzeiten?tag='.self::DAY);

        self::assertStringContainsString('tag=2026-03-09', (string) $crawler->filter('a.button')->first()->attr('href'));
        self::assertStringContainsString('tag=2026-03-11', (string) $crawler->filter('a.button')->last()->attr('href'));
    }

    public function testAnUnusableDayLeadsToTodayAndNotToAnError(): void
    {
        $client = $this->signedIn();
        $this->deviceInRoom('Wohnzimmer');

        $client->request('GET', '/heizzeiten?tag=gestern');

        // Eine Adresse aus einem alten Lesezeichen soll etwas zeigen.
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    /**
     * Ein Heizvorgang: erst zu, dann offen, dann wieder zu.
     */
    private function heat(SmartHomeDevice $device, string $start, int $steps): void
    {
        $moment = $this->moment($start);
        $measurements = [];

        for ($index = 0; $index < $steps; ++$index) {
            $at = $moment->modify(\sprintf('+%d minutes', $index * 5));
            $open = $index > 0 && $index < $steps - 1;

            $measurements[] = new Measurement($device, $at, MeasurementMetric::Valve, $open ? 60.0 : 0.0);
            $measurements[] = new Measurement($device, $at, MeasurementMetric::Target, 21.0);
        }

        $this->service(MeasurementRepository::class)->saveAll($measurements);
        $this->service(HeatingIntervals::class)->rebuild($device, $this->moment('00:00'), $this->moment('23:59'));
    }

    private function moment(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::DAY.' '.$time.':00', new \DateTimeZone('Europe/Berlin'));
    }

    private function deviceInRoom(string $name): SmartHomeDevice
    {
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), $name);

        $connection = new SmartHomeConnection(
            $property,
            'Anlage',
            FakeSmartHomeProvider::KIND,
            'http://anlage.example',
        );

        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room, $this->moment('00:00')->modify('-1 day'));

        self::assertInstanceOf(Room::class, $device->getRoom());

        return $device;
    }

    private function signedIn(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('heizzeiten@example.org'));

        return $client;
    }
}
