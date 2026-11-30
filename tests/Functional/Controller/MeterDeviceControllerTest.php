<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Erfassungsgeräte in der Oberfläche.
 *
 * Zugeordnet wird nie automatisch. Der Vorschlag steht als Schaltfläche da und wird
 * erst durch einen Klick zur Zuordnung — auch dann, wenn der Name genau übereinstimmt.
 *
 * Ein Gerät mit Ablesungen bleibt. Es zu löschen nähme einen abgerechneten Verbrauch
 * mit, und die Summe des Raums wäre danach eine andere.
 */
final class MeterDeviceControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('ablesung-betrachter@example.org'));

        $client->request('GET', '/abrechnung/erfassung');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/erfassung');

        self::assertResponseIsSuccessful();
    }

    public function testARoomWithoutADeviceStaysInTheList(): void
    {
        // Der Raum bleibt sichtbar und nennt beide Möglichkeiten: Entweder führt die
        // Abrechnung hier keines, oder die Zuordnung fehlt noch.
        $client = $this->administratorClient();
        $this->createRoom($this->unit(), 'Wohnzimmer');

        $text = $client->request('GET', '/abrechnung/erfassung')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Wohnzimmer', $text);
        self::assertStringContainsString('führt die Abrechnung kein Erfassungsgerät', $text);
    }

    public function testADeviceWithoutARoomIsShownSeparatelyAndKept(): void
    {
        $client = $this->administratorClient();
        $this->device($this->unit(), '11654649');

        $text = $client->request('GET', '/abrechnung/erfassung')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('ohne Raumzuordnung', $text);
        self::assertStringContainsString('11654649', $text);
    }

    public function testTheChainShowsOpenEndsAsOpenEnds(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '21956341', $this->createRoom($unit, 'Bad'));
        $device->setInstalledOn(new \DateTimeImmutable('2025-05-13'));
        $this->devices()->save($device);

        $text = $client->request('GET', '/abrechnung/erfassung')->text();

        // „in Betrieb" statt eines erfundenen Enddatums.
        self::assertStringContainsString('in Betrieb', $text);
    }

    public function testAGapBetweenTwoDevicesIsReported(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $earlier = $this->device($unit, '11654649', $room);
        $earlier->setInstalledOn(new \DateTimeImmutable('2024-12-01'));
        $earlier->setRemovedOn(new \DateTimeImmutable('2025-05-13'));
        $this->devices()->save($earlier);
        $later = $this->device($unit, '21956341', $room);
        $later->setInstalledOn(new \DateTimeImmutable('2025-05-20'));
        $this->devices()->save($later);

        $text = $client->request('GET', '/abrechnung/erfassung')->text();

        self::assertStringContainsString('Lücke zwischen zwei Geräten', $text);
        self::assertStringContainsString('7 Tage', $text);
        self::assertStringContainsString('vermutet', $text);
    }

    public function testTheSuggestionIsOfferedAndNotApplied(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Badezimmer');
        $device = $this->labelled($unit, '11654649', 'Bad');

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[action="'.$this->assignPath($device, $room).'"]'));
        // Der Vorschlag hat nichts gesetzt.
        self::assertFalse($this->devices()->findByNumber($unit, '11654649')?->hasRoom());
    }

    public function testTheSuggestionIsAppliedOnlyOnAClick(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Badezimmer');
        $device = $this->labelled($unit, '11654649', 'Bad');

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form[action="'.$this->assignPath($device, $room).'"]')->form());

        self::assertResponseRedirects('/abrechnung/erfassung');
        self::assertSame($room->getId(), $this->devices()->findByNumber($unit, '11654649')?->getRoom()?->getId());
    }

    public function testARoomOfAnotherUnitIsRefused(): void
    {
        // Eine Zuordnung über die Einheit hinweg ergäbe einen Verbrauch in der falschen
        // Abrechnung. Die Marke stammt aus einem gültigen Formular derselben Seite — geprüft
        // wird die fachliche Grenze und nicht die Marke.
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');
        $own = $this->createRoom($unit, 'Badezimmer');
        $foreign = $this->createRoom($this->createUnit($property, 'Zweite Wohnung'), 'Badezimmer');
        $device = $this->labelled($unit, '11654649', 'Bad');

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        $token = (string) $crawler->filter('form[action="'.$this->assignPath($device, $own).'"] input[name="_token"]')->attr('value');

        $client->request('POST', $this->assignPath($device, $foreign), ['_token' => $token]);

        self::assertResponseRedirects('/abrechnung/erfassung');
        self::assertFalse($this->devices()->findByNumber($unit, '11654649')?->hasRoom());
    }

    public function testTheAssignmentCanBeReleasedWithoutLosingTheDevice(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '11654649', $this->createRoom($unit, 'Bad'));

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form[action$="/raum-aufheben"]')->form());

        self::assertResponseRedirects('/abrechnung/erfassung');
        $kept = $this->devices()->findByNumber($unit, '11654649');
        self::assertInstanceOf(MeterDevice::class, $kept);
        self::assertFalse($kept->hasRoom());
    }

    public function testADeviceWithReadingsIsNotRemoved(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '11654649');
        $this->reading($device, $this->period($unit));

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form[action$="/entfernen"]')->form());

        self::assertResponseRedirects('/abrechnung/erfassung');
        self::assertNotNull($this->devices()->findByNumber($unit, '11654649'));
    }

    public function testADeviceWithoutReadingsIsRemoved(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '11654649');

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        $client->submit($crawler->filter('form[action$="/entfernen"]')->form());

        self::assertResponseRedirects('/abrechnung/erfassung');
        self::assertNull($this->devices()->findByNumber($unit, '11654649'));
    }

    public function testTheLabelOfADeviceCanBeCorrected(): void
    {
        // Die Bezeichnung steht neben der Nummer auf der Abrechnung und ist das Einzige,
        // woran der Betreiber ein Gerät im Raum wiedererkennt.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '11654649');

        $crawler = $client->request('GET', '/abrechnung/erfassung/'.$device->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submit($crawler->selectButton('Speichern')->form([
            'meter_device[label]' => 'Bad, Handtuchheizkörper',
        ]));

        self::assertResponseRedirects('/abrechnung/erfassung');
        self::assertSame('Bad, Handtuchheizkörper', $this->devices()->findByNumber($unit, '11654649')?->getLabel());
    }

    public function testADeviceIsCreatedThroughTheFormWithoutARoom(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $this->createRoom($unit, 'Bad');

        $crawler = $client->request('GET', '/abrechnung/erfassung/neu/'.$unit->getId());
        $client->submit($crawler->selectButton('Speichern')->form([
            'meter_device[number]' => '11654649',
            'meter_device[kind]' => MeterKind::HeatCostAllocator->value,
            'meter_device[label]' => 'Bad',
        ]));

        self::assertResponseRedirects('/abrechnung/erfassung');
        $device = $this->devices()->findByNumber($unit, '11654649');
        self::assertInstanceOf(MeterDevice::class, $device);
        self::assertSame('Bad', $device->getLabel());
        // Auch über das Formular entsteht keine Raumzuordnung von selbst.
        self::assertFalse($device->hasRoom());
    }

    public function testASubmissionWithoutANumberCreatesNothing(): void
    {
        // Ein Formular mit `data_class` und `empty_data` ruft seinen Erzeuger auch dann,
        // wenn ein Pflichtteil fehlt. Er muss dann nichts liefern — sonst entstünde ein
        // halbes Gerät, nur um es gleich darauf wegzuwerfen.
        $client = $this->administratorClient();
        $unit = $this->unit();

        $crawler = $client->request('GET', '/abrechnung/erfassung/neu/'.$unit->getId());
        $crawler = $client->submit($crawler->selectButton('Speichern')->form([
            'meter_device[number]' => '',
            'meter_device[kind]' => MeterKind::HeatCostAllocator->value,
        ]));

        // Ein abgewiesenes Formular antwortet mit 422 und liefert die Seite samt Meldung
        // am Feld — keine Fehlerseite und kein halber Datensatz.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->devices()->findForUnit($unit));
        self::assertStringContainsString('Gerätenummer', $crawler->text());
    }

    private function assignPath(MeterDevice $device, Room $room): string
    {
        return '/abrechnung/erfassung/'.$device->getId().'/raum/'.$room->getId();
    }

    private function labelled(Unit $unit, string $number, string $label): MeterDevice
    {
        $device = $this->device($unit, $number);
        $device->setLabel($label);
        $this->devices()->save($device);

        return $device;
    }

    private function reading(MeterDevice $device, BillingPeriod $period): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of('412'));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function period(Unit $unit): BillingPeriod
    {
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function device(Unit $unit, string $number, ?Room $room = null): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->devices()->save($device);

        return $device;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function devices(): MeterDeviceRepository
    {
        return $this->service(MeterDeviceRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('ablesung-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
