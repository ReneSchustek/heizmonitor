<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Der Verbrauchsvergleich in der Oberfläche.
 *
 * Das Leitbeispiel steht auf dieser Seite: 313 → 643, und daneben alles, was
 * die Zahl relativiert — Periodenlänge, Schätzwert, Gerätewechsel, fehlende Messung.
 */
final class ConsumptionControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('vergleich-betrachter@example.org'));

        $client->request('GET', '/abrechnung/vergleich');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/abrechnung/vergleich');

        self::assertResponseIsSuccessful();
    }

    public function testAUnitWithoutPeriodsSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->unit();

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('keine Abrechnungsperiode erfasst', $text);
    }

    public function testPeriodsWithoutReadingsSaySoInsteadOfShowingZero(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $this->createRoom($unit, 'Wohnzimmer');
        $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertStringContainsString('noch keine Ablesung vor', $text);
        self::assertStringNotContainsString('0,00', $text);
    }

    public function testTheCaseFromTheOriginalDescriptionIsOnThePage(): void
    {
        $client = $this->administratorClient();
        $unit = $this->doubledConsumption();

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('313', $text);
        self::assertStringContainsString('643', $text);
        // Absolute Änderung und Prozentwert stehen daneben.
        self::assertStringContainsString('330 Einheiten', $text);
        self::assertStringContainsString('105 %', $text);
        self::assertStringContainsString('steigend', $text);
        self::assertSame('Wohnung', $unit->getName());
    }

    public function testThePeriodLengthStandsBesideTheColumn(): void
    {
        // 313 in elf Monaten gegen 643 in zwölf ist kein Vergleich, solange die Länge nicht
        // danebensteht.
        $client = $this->administratorClient();
        $this->doubledConsumption();

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertStringContainsString('366 Tage', $text);
        self::assertStringContainsString('365 Tage', $text);
    }

    public function testARoomWithoutADeviceShowsAnEmptyCellAndAnExplanation(): void
    {
        $client = $this->administratorClient();
        $unit = $this->doubledConsumption();
        $this->createRoom($unit, 'Abstellkammer');

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertStringContainsString('Abstellkammer', $text);
        self::assertStringContainsString('nicht gemessen', $text);
        self::assertStringContainsString('Eine Null stünde hier für', $text);
    }

    public function testTheNormalisedValueStandsBesideTheRawValue(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-09-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertStringContainsString('unterschiedlich lang', $text);
        // Der Rohwert bleibt sichtbar; die Normierung steht daneben.
        self::assertStringContainsString('313', $text);
        self::assertStringContainsString('je 30 Tage', $text);
    }

    public function testAnEstimateIsMarkedInTheTable(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $reading = $this->reading($this->device($unit, '11654649', $room), $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '313');
        $reading->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($reading);

        $crawler = $client->request('GET', '/abrechnung/vergleich');

        self::assertGreaterThan(0, $crawler->filter('.badge--warn')->count());
        self::assertStringContainsString('geschätzt', $crawler->text());
    }

    public function testAPercentageFromAnEstimateIsMarkedAsSuch(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $second = $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');
        $second->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($second);

        $text = $client->request('GET', '/abrechnung/vergleich')->text();

        self::assertStringContainsString('aus Schätzwert', $text);
    }

    public function testADeviceChangeIsMarkedAndLinksToTheChain(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $earlier = $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13');
        $later = $this->device($unit, '21956341', $room, '2025-05-13');
        $this->reading($earlier, $period, '284');
        $this->reading($later, $period, '138');
        $this->service(DeviceHistoryRepository::class)->save(
            new DeviceHistory($earlier, $later, new \DateTimeImmutable('2025-05-13')),
        );

        $crawler = $client->request('GET', '/abrechnung/vergleich');

        self::assertStringContainsString('422', $crawler->text());
        self::assertStringContainsString('Gerätewechsel', $crawler->text());
        self::assertGreaterThan(0, $crawler->filter('a[href="/abrechnung/wechsel"]')->count());
    }

    public function testTheMostConspicuousRoomComesFirstWhenSortedByPercent(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $calm = $this->createRoom($unit, 'Bad');
        $loud = $this->createRoom($unit, 'Wohnzimmer');
        $first = $this->period($unit, '2023/24', '2023-12-01', '2024-11-30');
        $second = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $calmDevice = $this->device($unit, '11654649', $calm);
        $loudDevice = $this->device($unit, '21956341', $loud);
        $this->reading($calmDevice, $first, '100');
        $this->reading($calmDevice, $second, '110');
        $this->reading($loudDevice, $first, '313');
        $this->reading($loudDevice, $second, '643');

        $crawler = $client->request('GET', '/abrechnung/vergleich?sortierung=prozent');
        $rooms = $crawler->filter('tbody tr th')->each(static fn ($node): string => trim($node->text()));

        self::assertSame(['Wohnzimmer', 'Bad'], $rooms);
    }

    public function testTheSumRowStandsUnderTheTable(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $living = $this->createRoom($unit, 'Wohnzimmer');
        $bath = $this->createRoom($unit, 'Bad');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device($unit, '11654649', $living), $period, '643');
        $this->reading($this->device($unit, '21956341', $bath), $period, '138');

        $crawler = $client->request('GET', '/abrechnung/vergleich');

        self::assertStringContainsString('Alle Räume', $crawler->filter('tfoot')->text());
        self::assertStringContainsString('781', $crawler->filter('tfoot')->text());
    }

    public function testTheRoomDetailShowsTheDevelopmentOfThatRoom(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        $text = $client->request('GET', '/raum/'.$room->getId().'/abrechnung')->text();

        self::assertStringContainsString('330 Einheiten', $text);
        self::assertStringContainsString('105 %', $text);
        self::assertStringContainsString('steigend', $text);
        self::assertStringContainsString('478', $text);
    }

    public function testTheChartSwitchesToASingleRoom(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        // Ohne Wahl die Balken über alle Räume …
        $crawler = $client->request('GET', '/abrechnung/vergleich');
        self::assertGreaterThan(0, $crawler->filter('.chart__bar')->count());
        // Ein Balken ohne Maßstab ordnet nur ein.
        self::assertStringContainsString('höchste Balken', $crawler->filter('main')->text());
        self::assertSame(0, $crawler->filter('.chart__line')->count());

        // … mit Wahl die Linie des einen Raums.
        $crawler = $client->request('GET', '/abrechnung/vergleich?raum='.$room->getId());
        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->filter('.chart__bar')->count());
        self::assertGreaterThan(0, $crawler->filter('.chart__line')->count());
        self::assertStringContainsString('Der Verlauf von Wohnzimmer', $crawler->text());
    }

    public function testAGuessedRoomLeadsBackToTheBarsInsteadOfAnError(): void
    {
        $client = $this->administratorClient();
        $this->doubledConsumption();

        $crawler = $client->request('GET', '/abrechnung/vergleich?raum=999999');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('.chart__bar')->count());
    }

    public function testAnEstimateInTheLineIsAnOpenPoint(): void
    {
        // Die Unterscheidung liegt in der Form und nicht in der Farbe.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $second = $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');
        $second->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($second);

        $crawler = $client->request('GET', '/abrechnung/vergleich?raum='.$room->getId());

        self::assertSame(1, $crawler->filter('.chart__dot--estimate')->count());
        self::assertSame(2, $crawler->filter('.chart__dot')->count());
    }

    public function testTheLineBreaksAtAnUnmeasuredPeriod(): void
    {
        // Eine durchgezogene Linie über eine nicht gemessene Periode behauptete einen
        // Verlauf, den niemand kennt.
        $client = $this->administratorClient();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room, '2023-12-01', '2024-12-01');
        $later = $this->device($unit, '21956341', $room, '2025-12-01');
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($later, $this->period($unit, '2025/26', '2025-12-01', '2026-11-30'), '643');

        $crawler = $client->request('GET', '/abrechnung/vergleich?raum='.$room->getId());

        // Zwei einzelne Punkte, keine Linie: Zwischen ihnen liegt eine Lücke.
        self::assertSame(2, $crawler->filter('.chart__dot')->count());
        self::assertSame(0, $crawler->filter('.chart__line')->count());
    }

    /**
     * Das Leitbeispiel: 313 im ersten, 643 im zweiten Abrechnungsjahr.
     */
    private function doubledConsumption(): Unit
    {
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        return $unit;
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(Unit $unit, string $number, ?Room $room = null, ?string $installedOn = null, ?string $removedOn = null): MeterDevice
    {
        $device = new MeterDevice($unit, $number, MeterKind::HeatCostAllocator);
        $device->setRoom($room);
        $device->setInstalledOn(null === $installedOn ? null : new \DateTimeImmutable($installedOn));
        $device->setRemovedOn(null === $removedOn ? null : new \DateTimeImmutable($removedOn));
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(Unit $unit, string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($unit, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('vergleich-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
