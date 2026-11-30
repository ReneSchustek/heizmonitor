<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Gerätewechsel in der Oberfläche.
 *
 * Der Wechsel behauptet eine Nachfolge und richtet keine Zeiträume. Passen Ausbau- und
 * Einbautag nicht zusammen, steht der Widerspruch auf der Seite — welche der beiden Angaben
 * falsch ist, weiß nur, wer die Abrechnung vor sich hat.
 */
final class DeviceHistoryControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('wechsel-betrachter@example.org'));

        $client->request('GET', '/abrechnung/wechsel');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/wechsel');

        self::assertResponseIsSuccessful();
    }

    public function testAUnitWithoutAChangeSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->unit();

        $text = $client->request('GET', '/abrechnung/wechsel')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('kein Gerätewechsel eingetragen', $text);
    }

    public function testAChangeIsCreatedAndLeavesTheDeviceRangesAlone(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $removed = $this->device($unit, '11654649', $room);
        $installed = $this->device($unit, '21956341', $room);

        $crawler = $client->request('GET', '/abrechnung/wechsel/neu/'.$unit->getId());
        $client->submit($crawler->selectButton('Speichern')->form([
            'device_history[removedDevice]' => (string) $removed->getId(),
            'device_history[installedDevice]' => (string) $installed->getId(),
            'device_history[changedOn]' => '2025-05-13',
        ]));

        self::assertResponseRedirects('/abrechnung/wechsel');
        self::assertCount(1, $this->changes()->findForUnit($unit));
        // Geglättet wird nichts: Die Zeiträume der Geräte bleiben, wie sie waren.
        self::assertNull($this->devices()->findByNumber($unit, '11654649')?->getRemovedOn());
        self::assertNull($this->devices()->findByNumber($unit, '21956341')?->getInstalledOn());
    }

    public function testADeviceThatReplacesItselfIsRefused(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $device = $this->device($unit, '11654649');

        $crawler = $client->request('GET', '/abrechnung/wechsel/neu/'.$unit->getId());
        $crawler = $client->submit($crawler->selectButton('Speichern')->form([
            'device_history[removedDevice]' => (string) $device->getId(),
            'device_history[installedDevice]' => (string) $device->getId(),
            'device_history[changedOn]' => '2025-05-13',
        ]));

        self::assertSame([], $this->changes()->findForUnit($unit));
        self::assertStringContainsString('ist kein Wechsel', $crawler->text());
    }

    public function testADocumentedChangeWithMismatchedDaysIsReported(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $removed = $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13');
        $installed = $this->device($unit, '21956341', $room, '2025-05-01', null);
        $this->change($removed, $installed, '2025-05-13');

        $text = $client->request('GET', '/abrechnung/wechsel')->text();

        self::assertStringContainsString('Zwei Geräte zählen gleichzeitig', $text);
        self::assertStringContainsString('12 Tage', $text);
        self::assertStringNotContainsString('vermutet', $text);
    }

    public function testAMatchingChangeIsNoContradiction(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $removed = $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13');
        $installed = $this->device($unit, '21956341', $room, '2025-05-13', null);
        $this->change($removed, $installed, '2025-05-13');

        $text = $client->request('GET', '/abrechnung/wechsel')->text();

        self::assertStringNotContainsString('Lücke zwischen zwei Geräten', $text);
        self::assertStringNotContainsString('Zwei Geräte zählen gleichzeitig', $text);
    }

    public function testTheHandoverValuesStandSideBySide(): void
    {
        // Endstand des alten und Anfangsstand des neuen Geräts werden nicht verrechnet:
        // Nebeneinander zeigt sich ein falsch übertragener Stand.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $change = $this->change(
            $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13'),
            $this->device($unit, '21956341', $room, '2025-05-13', null),
            '2025-05-13',
        );
        $change->setRemovedEndValue(Quantity::of('284'));
        $change->setInstalledStartValue(Quantity::of('0'));
        $this->changes()->save($change);

        $text = $client->request('GET', '/abrechnung/wechsel')->text();

        self::assertStringContainsString('284', $text);
        self::assertStringContainsString('Endstand des alten Geräts', $text);
    }

    public function testTheDayOfTheChangeCanBeCorrected(): void
    {
        // Das Wechseldatum steht auf einem Montagezettel und wird beim Eintragen vertippt.
        // Es teilt den Verbrauch zwischen zwei Geräten — ein Tag daneben verschiebt Geld.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $change = $this->change(
            $this->device($unit, '11654649', $room),
            $this->device($unit, '21956341', $room),
            '2025-05-13',
        );

        $crawler = $client->request('GET', '/abrechnung/wechsel/'.$change->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submit($crawler->selectButton('Speichern')->form([
            'device_history[changedOn]' => '2025-05-16',
        ]));

        self::assertResponseRedirects('/abrechnung/wechsel');
        self::assertSame('2025-05-16', $this->changes()->findForUnit($unit)[0]->getChangedOn()->format('Y-m-d'));
    }

    public function testRemovingTheChangeLeavesTheDevices(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $this->change(
            $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13'),
            $this->device($unit, '21956341', $room, '2025-05-13', null),
            '2025-05-13',
        );

        $crawler = $client->request('GET', '/abrechnung/wechsel');
        $client->submit($crawler->filter('form[action$="/entfernen"]')->form());

        self::assertResponseRedirects('/abrechnung/wechsel');
        self::assertSame([], $this->changes()->findForUnit($unit));
        self::assertCount(2, $this->devices()->findForUnit($unit));
    }

    public function testASubmissionWithoutADateCreatesNothing(): void
    {
        // Wie beim Gerät: Fehlt ein Pflichtteil, entsteht kein halber Datensatz.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $removed = $this->device($unit, '11654649');
        $installed = $this->device($unit, '21956341');

        $crawler = $client->request('GET', '/abrechnung/wechsel/neu/'.$unit->getId());
        $client->submit($crawler->selectButton('Speichern')->form([
            'device_history[removedDevice]' => (string) $removed->getId(),
            'device_history[installedDevice]' => (string) $installed->getId(),
            'device_history[changedOn]' => '',
        ]));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->changes()->findForUnit($unit));
    }

    private function change(MeterDevice $removed, MeterDevice $installed, string $day): DeviceHistory
    {
        $change = new DeviceHistory($removed, $installed, new \DateTimeImmutable($day));
        $this->changes()->save($change);

        return $change;
    }

    private function device(Unit $unit, string $number, ?Room $room = null, ?string $installedOn = null, ?string $removedOn = null): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $device->setInstalledOn(null === $installedOn ? null : new \DateTimeImmutable($installedOn));
        $device->setRemovedOn(null === $removedOn ? null : new \DateTimeImmutable($removedOn));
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

    private function changes(): DeviceHistoryRepository
    {
        return $this->service(DeviceHistoryRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('wechsel-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
