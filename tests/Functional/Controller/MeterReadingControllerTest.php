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
 * Die Ablesungen in der Oberfläche.
 *
 * Der Gerätewechsel steht auf der Seite: zwei Geräte, ein Raum, eine Periode, und die
 * Summe geht über beide. Wer nur das aktuelle Gerät liest, sieht die halbe Wahrheit.
 *
 * Ein Schätzwert ist auch in der Summe als solcher erkennbar — nicht nur in der Zeile,
 * aus der er stammt.
 */
final class MeterReadingControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('ablesungsliste-betrachter@example.org'));
        $period = $this->period($this->unit());

        $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAPeriodWithoutReadingsSaysSoInsteadOfShowingZero(): void
    {
        $client = $this->administratorClient();
        $period = $this->period($this->unit());

        $text = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('keine Ablesung erfasst', $text);
        self::assertStringNotContainsString('0,00', $text);
    }

    public function testTheSumSpansTheDeviceChange(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $room = $this->createRoom($unit, 'Bad');
        $this->reading($this->device($unit, '11654649', $room), $period, '284');
        $this->reading($this->device($unit, '21956341', $room), $period, '138');

        // Die Summen stehen einmal, und zwar beim Verbrauch: Die Liste zeigt die
        // einzelnen Ablesungen, nicht dieselbe Tabelle ein zweites Mal.
        $text = $client->request('GET', '/abrechnung/'.$period->getId().'/verbrauch')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('422', $text);
        self::assertStringContainsString('über mehrere Geräte summiert', $text);
    }

    public function testAnEstimateIsMarkedInTheRowAndInTheSum(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $reading = $this->reading($this->device($unit, '11654649', $this->createRoom($unit, 'Bad')), $period, '284');
        $reading->setEstimated(true);
        $this->readings()->save($reading);

        // Einmal in der Zeile der Ablesung, einmal in der Summe nebenan.
        self::assertCount(
            1,
            $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen')->filter('.badge--warn'),
        );
        self::assertCount(
            1,
            $client->request('GET', '/abrechnung/'.$period->getId().'/verbrauch')->filter('.badge--warn'),
        );
    }

    public function testADeviceWithoutARoomIsCountedAndNamed(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $this->reading($this->device($unit, '9999'), $period, '42');

        $text = $client->request('GET', '/abrechnung/'.$period->getId().'/verbrauch')->text();

        self::assertStringContainsString('ohne Raumzuordnung', $text);
        self::assertStringContainsString('42', $text);
    }

    public function testAReadingIsCreatedThroughTheForm(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $device = $this->device($unit, '11654649');

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/neu');
        $client->submit($crawler->selectButton('Speichern')->form([
            'meter_reading[device]' => (string) $device->getId(),
            'meter_reading[consumption]' => '412,5',
        ]));

        self::assertResponseRedirects('/abrechnung/'.$period->getId().'/ablesungen');
        self::assertSame('412.500', $this->readings()->findForDeviceAndPeriod($device, $period)?->getConsumption()->amount);
    }

    public function testAnUnreadableConsumptionIsRefusedInsteadOfBecomingZero(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $device = $this->device($unit, '11654649');

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/neu');
        $crawler = $client->submit($crawler->selectButton('Speichern')->form([
            'meter_reading[device]' => (string) $device->getId(),
            'meter_reading[consumption]' => 'etwa vierhundert',
        ]));

        self::assertNull($this->readings()->findForDeviceAndPeriod($device, $period));
        self::assertStringContainsString('Bitte eine Menge eintragen', $crawler->text());
    }

    public function testASecondReadingForTheSameDeviceIsRefused(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $device = $this->device($unit, '11654649');
        $this->reading($device, $period, '284');

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/neu');
        $crawler = $client->submit($crawler->selectButton('Speichern')->form([
            'meter_reading[device]' => (string) $device->getId(),
            'meter_reading[consumption]' => '138',
        ]));

        // Zwei Ablesungen über denselben Zeitraum wären ein doppelter Verbrauch, den keine
        // Auswertung mehr auseinanderhält.
        self::assertSame(1, $this->readings()->countForDevice($device));
        self::assertStringContainsString('bereits eine Ablesung', $crawler->text());
    }

    public function testAClosedPeriodIsLockedAgainstNewReadings(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $period->close(new \DateTimeImmutable('2026-09-04'));
        $this->service(BillingPeriodRepository::class)->save($period);

        $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/neu');

        self::assertResponseRedirects('/abrechnung/'.$period->getId().'/ablesungen');
    }

    public function testAMistypedConsumptionCanBeCorrected(): void
    {
        // Eine Ablesung wird vom Papier abgetippt. Der Zahlendreher fällt erst auf, wenn
        // die Verteilung nicht aufgeht — und dann muss der Weg zurück offen sein.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $device = $this->device($unit, '11654649');
        $reading = $this->reading($device, $period, '284');

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/'.$reading->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submit($crawler->selectButton('Speichern')->form([
            'meter_reading[consumption]' => '248',
        ]));

        self::assertResponseRedirects('/abrechnung/'.$period->getId().'/ablesungen');
        self::assertSame('248.000', $this->readings()->findForDeviceAndPeriod($device, $period)?->getConsumption()->amount);
    }

    public function testAReadingOfAnotherPeriodIsNotEditableHere(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $other = $this->createPeriod($unit, 'Abrechnung 2025/2026', '2025-12-01', '2026-11-30');
        $reading = $this->reading($this->device($unit, '11654649'), $other, '284');

        $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen/'.$reading->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAReadingIsRemoved(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $device = $this->device($unit, '11654649');
        $this->reading($device, $period, '284');

        $crawler = $client->request('GET', '/abrechnung/'.$period->getId().'/ablesungen');
        $client->submit($crawler->filter('form[action$="/entfernen"]')->form());

        self::assertResponseRedirects('/abrechnung/'.$period->getId().'/ablesungen');
        self::assertNull($this->readings()->findForDeviceAndPeriod($device, $period));
    }

    public function testTheConsumptionHasItsOwnPage(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $period = $this->period($unit);
        $this->reading($this->device($unit, '11654649', $this->createRoom($unit, 'Bad')), $period, '284');

        $text = $client->request('GET', '/abrechnung/'.$period->getId().'/verbrauch')->text();

        self::assertStringContainsString('Verbrauch laut Abrechnung', $text);
        self::assertStringContainsString('284', $text);
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->readings()->save($reading);

        return $reading;
    }

    private function device(Unit $unit, string $number, ?Room $room = null): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(Unit $unit): BillingPeriod
    {
        return $this->createPeriod($unit, 'Abrechnung 2024/2025', '2024-12-01', '2025-11-30');
    }

    private function createPeriod(Unit $unit, string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($unit, $name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function readings(): MeterReadingRepository
    {
        return $this->service(MeterReadingRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('ablesungsliste-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
