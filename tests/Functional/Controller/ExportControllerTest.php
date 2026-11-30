<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\ExportJob;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Enum\ExportFormat;
use App\Enum\ExportState;
use App\Enum\ExportSubject;
use App\Enum\MeasurementMetric;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ExportJobRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\Export\ExportRunner;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Ausgabe der eigenen Daten in der Oberfläche.
 *
 * Ein Lauf steht sofort in der Liste. Er entsteht im Hintergrund; ein Export über zwei
 * Jahre Messwerte darf keinen Aufruf blockieren.
 *
 * Die Druckansicht ist der Weg zum PDF und nimmt keinen Umweg über eine Datei.
 */
final class ExportControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('export-betrachter@example.org'));

        $client->request('GET', '/export');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/export');

        self::assertResponseIsSuccessful();
    }

    public function testTheFormOffersSubjectFormatAndScope(): void
    {
        $client = $this->administratorClient();
        $this->propertyWithRoom();

        $crawler = $client->request('GET', '/export');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('select[name="export[subject]"]')->count());
        self::assertGreaterThan(0, $crawler->filter('select[name="export[format]"]')->count());
        self::assertGreaterThan(0, $crawler->filter('input[name="export[from]"]')->count());
    }

    public function testARunIsQueuedAndListed(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRoom();

        $client->request('GET', '/export');
        $client->submitForm('Ausgabe anstoßen', [
            'export[subject]' => ExportSubject::Measurements->value,
            'export[format]' => ExportFormat::Csv->value,
        ]);

        self::assertResponseRedirects('/export');
        $jobs = $this->service(ExportJobRepository::class)->findForProperty($property);
        self::assertCount(1, $jobs);
        // Im Hintergrund: Der Lauf steht in der Schlange, die Datei kommt danach.
        self::assertSame(ExportState::Pending, $jobs[0]->getState());
    }

    public function testTheFileCanBeDownloadedOnceItIsReady(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRoom();

        $client->request('GET', '/export');
        $client->submitForm('Ausgabe anstoßen', [
            'export[subject]' => ExportSubject::Measurements->value,
            'export[format]' => ExportFormat::Csv->value,
        ]);

        $job = $this->service(ExportJobRepository::class)->findForProperty($property)[0];
        $this->service(ExportRunner::class)->run($job);

        $client->request('GET', '/export/'.$job->getId().'/datei');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/csv', (string) $client->getResponse()->headers->get('Content-Type'));
    }

    public function testARunWithoutAFileIsNotDownloadable(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRoom();

        $client->request('GET', '/export');
        $client->submitForm('Ausgabe anstoßen', [
            'export[subject]' => ExportSubject::Measurements->value,
            'export[format]' => ExportFormat::Csv->value,
        ]);

        $job = $this->service(ExportJobRepository::class)->findForProperty($property)[0];
        $client->request('GET', '/export/'.$job->getId().'/datei');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testARunCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRoom();

        $client->request('GET', '/export');
        $client->submitForm('Ausgabe anstoßen', [
            'export[subject]' => ExportSubject::Measurements->value,
            'export[format]' => ExportFormat::Csv->value,
        ]);

        $client->request('GET', '/export');
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/export');
        self::assertSame([], $this->service(ExportJobRepository::class)->findForProperty($property));
    }

    public function testThePdfFormatLeadsToThePrintPage(): void
    {
        $client = $this->administratorClient();
        $this->propertyWithRoom();

        $client->request('GET', '/export');
        $client->submitForm('Ausgabe anstoßen', [
            'export[subject]' => ExportSubject::Anomalies->value,
            'export[format]' => ExportFormat::Pdf->value,
        ]);

        // Kein Lauf, kein Wartestand: Die Druckansicht entsteht unmittelbar.
        self::assertResponseRedirects();
        $crawler = $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Druckdialog', $crawler->text());
        self::assertStringContainsString('Auffälligkeiten', $crawler->text());
    }

    public function testAForeignRunIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->propertyWithRoom();
        $foreign = $this->createProperty('Zweites Haus');

        $job = new ExportJob(
            $foreign,
            ExportSubject::Measurements,
            ExportFormat::Csv,
            [],
            $this->service(ClockInterface::class)->now(),
        );
        $this->service(ExportJobRepository::class)->save($job);

        $client->request('GET', '/export/'.$job->getId().'/datei');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testThePrintPageShowsTheRowsThemselves(): void
    {
        $client = $this->administratorClient();
        $property = $this->propertyWithRoom();
        $this->measure($property);

        $crawler = $client->request('GET', '/export/druck?subject='.ExportSubject::Measurements->value);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Wohnzimmer', $crawler->text());
        self::assertStringContainsString('21,5', $crawler->text());
    }

    public function testWithoutAPropertyThePrintPageLeadsBack(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/export/druck');

        self::assertResponseRedirects('/export');
    }

    private function propertyWithRoom(): Property
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $room = $this->createRoom($unit, 'Wohnzimmer');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($device, $room);

        return $property;
    }

    private function measure(Property $property): void
    {
        $device = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property)[0];
        $manager = $this->service(EntityManagerInterface::class);

        $manager->persist(new Measurement(
            $device,
            $this->service(ClockInterface::class)->now(),
            MeasurementMetric::Temperature,
            21.5,
        ));
        $manager->flush();
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser($this->createUser('export-verwalter@example.org', UserRole::Admin));

        return $client;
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
