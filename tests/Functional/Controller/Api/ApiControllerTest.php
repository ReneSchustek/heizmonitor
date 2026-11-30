<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller\Api;

use App\Entity\Anomaly;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\DailyStatistic;
use App\Entity\HeatingInterval;
use App\Entity\Measurement;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Enum\AnomalyKind;
use App\Enum\ApiScope;
use App\Enum\Capability;
use App\Enum\ControlOperation;
use App\Enum\CostKind;
use App\Enum\DetectionStage;
use App\Enum\FindingSeverity;
use App\Enum\MeasurementMetric;
use App\Enum\MeterKind;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Port\Dto\ControlAction;
use App\Repository\AnomalyRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\HeatingIntervalRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ApiTokens;
use App\Service\ControlPlanner;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\HeatingControlService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\DetectedInterval;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use App\ValueObject\StatisticValues;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * Die Schnittstelle über den tatsächlichen Bestand.
 *
 * Kein Endpunkt ohne Token. Das ist die erste Zusage; die zweite ist, dass ein Widerruf
 * sofort wirkt — es gibt keine Sitzung, die ihn überdauern könnte.
 *
 * Ein Lesetoken stellt nichts. Die gefährlichste Stelle der ganzen Schnittstelle ist der
 * eine schreibende Endpunkt; er verlangt einen eigenen Rechteumfang und zwei Aufrufe.
 *
 * Eine Fehlermeldung geht nach außen. Sie darf sagen, was der Aufrufer falsch gemacht
 * hat, und nichts über den Aufbau der Anwendung.
 */
final class ApiControllerTest extends WebTestCase
{
    use CreatesStructure;

    public function testWithoutATokenNothingIsAnswered(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/rooms');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
        self::assertSame('missing_token', $this->bodyOf($client)['error']['code']);
    }

    public function testAnUnknownTokenIsRejected(): void
    {
        $client = self::createClient();

        $this->get($client, '/api/v1/rooms', 'hzm_gibtsnicht');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
        self::assertSame('invalid_token', $this->bodyOf($client)['error']['code']);
    }

    public function testARevokedTokenIsRejectedImmediately(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithRooms();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/rooms', $secret);
        self::assertResponseIsSuccessful();

        $tokens = $this->service(ApiTokens::class);
        $token = $tokens->verify($secret);
        self::assertNotNull($token);
        $tokens->revoke($token);

        $this->get($client, '/api/v1/rooms', $secret);

        // Kein Zwischenspeicher, keine Sitzung: Der Widerruf wirkt beim nächsten Aufruf.
        self::assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
    }

    public function testAnExpiredTokenIsRejected(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();
        $secret = $this->issue(ApiScope::Read, new \DateTimeImmutable('2020-01-01 00:00:00'));

        $this->get($client, '/api/v1/rooms', $secret);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
    }

    public function testTheRoomsEndpointAnswersWithItsData(): void
    {
        $client = self::createClient();
        $property = $this->propertyWithRooms();

        $this->get($client, '/api/v1/rooms', $this->issue(ApiScope::Read));
        $body = $this->bodyOf($client);

        self::assertResponseIsSuccessful();
        self::assertCount(2, $body['data']);
        self::assertSame('Wohnzimmer', $body['data'][0]['name']);
        self::assertSame($property->getId(), $body['data'][0]['propertyId']);
        self::assertNull($body['next']);
    }

    public function testItPagesOverACursorAndDeliversEveryEntryOnce(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithRooms();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/rooms?limit=1', $secret);
        $first = $this->bodyOf($client);

        self::assertCount(1, $first['data']);
        self::assertNotNull($first['next']);

        $this->get($client, '/api/v1/rooms?limit=1&cursor='.$first['next'], $secret);
        $second = $this->bodyOf($client);

        self::assertCount(1, $second['data']);
        self::assertNotSame($first['data'][0]['id'], $second['data'][0]['id']);
        // Am Ende fehlt der Zeiger — daran erkennt der Aufrufer, dass er durch ist.
        self::assertNull($second['next']);
    }

    public function testAFilterNarrowsTheResult(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithRooms();
        $other = $this->createProperty('Zweites Haus');
        $this->createRoom($this->createUnit($other, 'Fremde Wohnung'), 'Fremdes Zimmer');
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/rooms?property='.$property->getId(), $secret);

        self::assertCount(2, $this->bodyOf($client)['data']);

        $this->get($client, '/api/v1/rooms?property='.$other->getId(), $secret);

        self::assertCount(1, $this->bodyOf($client)['data']);
    }

    public function testEveryReadEndpointAnswers(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithRooms();
        $secret = $this->issue(ApiScope::Read);

        foreach (self::readEndpoints() as $path) {
            $this->get($client, $path, $secret);

            self::assertResponseIsSuccessful(\sprintf('Endpunkt %s antwortet nicht.', $path));
            self::assertArrayHasKey('data', $this->bodyOf($client));
        }
    }

    public function testADeviceCarriesItsStateAndItsRoom(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();

        $this->get($client, '/api/v1/devices', $this->issue(ApiScope::Read));
        $body = $this->bodyOf($client);

        self::assertCount(2, $body['data']);
        self::assertNotNull($body['data'][0]['roomId']);
        self::assertArrayHasKey('state', $body['data'][0]);
    }

    public function testEveryEndpointDeliversItsShape(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);

        foreach (self::readEndpoints() as $path) {
            $this->get($client, $path.'?property='.$property->getId(), $secret);
            $body = $this->bodyOf($client);

            self::assertResponseIsSuccessful(\sprintf('Endpunkt %s antwortet nicht.', $path));
            self::assertNotSame([], $body['data'], \sprintf('Endpunkt %s liefert nichts.', $path));
            self::assertArrayHasKey('id', $body['data'][0]);
        }
    }

    public function testAMeasurementCarriesItsOrigin(): void
    {
        $client = self::createClient();
        $this->propertyWithData();

        $this->get($client, '/api/v1/measurements', $this->issue(ApiScope::Read));
        $first = $this->bodyOf($client)['data'][0];

        self::assertSame('measured', $first['origin']);
        self::assertFalse($first['forecast']);
        self::assertStringEndsWith('+00:00', (string) $first['measuredAt']);
    }

    public function testAConsumptionIsAStringAndNotAFloatingPointNumber(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/billing-readings', $secret);
        self::assertIsString($this->bodyOf($client)['data'][0]['consumption']['amount']);

        $this->get($client, '/api/v1/costs', $secret);
        $amount = $this->bodyOf($client)['data'][0]['amount'];
        self::assertIsString($amount['amount']);
        self::assertSame('EUR', $amount['currency']);
    }

    public function testAHeatingIntervalCarriesSecondsAndNeverAConsumption(): void
    {
        $client = self::createClient();
        $this->propertyWithData();

        $this->get($client, '/api/v1/heating-intervals', $this->issue(ApiScope::Read));
        $first = $this->bodyOf($client)['data'][0];

        // Heizaktivität ist abgeleitet und niemals ein Verbrauch.
        self::assertSame(3600, $first['seconds']);
        self::assertSame('derived', $first['origin']);
        self::assertArrayNotHasKey('consumption', $first);
    }

    public function testTheMeasurementFiltersNarrowDownToOneValue(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);
        $deviceId = $this->bodyOfPath($client, '/api/v1/devices', $secret)['data'][0]['id'];

        $this->get($client, '/api/v1/measurements?metric=temperature&device='.$deviceId, $secret);
        self::assertCount(2, $this->bodyOf($client)['data']);

        $this->get($client, '/api/v1/measurements?metric=target', $secret);
        self::assertCount(0, $this->bodyOf($client)['data']);

        $this->get($client, '/api/v1/measurements?room='.$this->roomIds($property)[0], $secret);
        self::assertCount(2, $this->bodyOf($client)['data']);
    }

    public function testATimeRangeCutsBothEnds(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/measurements?from=2100-01-01T00:00:00%2B00:00', $secret);
        self::assertCount(0, $this->bodyOf($client)['data']);

        $this->get($client, '/api/v1/measurements?until=2000-01-01T00:00:00%2B00:00', $secret);
        self::assertCount(0, $this->bodyOf($client)['data']);
    }

    public function testTheCursorOverAMomentDeliversEveryValueOnce(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/measurements?limit=1', $secret);
        $first = $this->bodyOf($client);

        self::assertNotNull($first['next']);

        $this->get($client, '/api/v1/measurements?limit=1&cursor='.$first['next'], $secret);
        $second = $this->bodyOf($client);

        self::assertNotSame($first['data'][0]['id'], $second['data'][0]['id']);
        self::assertNull($second['next']);
    }

    public function testTheStatisticsFilterByRoomAndDay(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithData();
        $secret = $this->issue(ApiScope::Read);

        $this->get($client, '/api/v1/statistics?room='.$this->roomIds($property)[0], $secret);
        $first = $this->bodyOf($client)['data'][0];

        self::assertSame(21.5, $first['temperatureAverage']);
        self::assertSame('derived', $first['origin']);

        $this->get($client, '/api/v1/statistics?until=2000-01-01T00:00:00%2B00:00', $secret);
        self::assertCount(0, $this->bodyOf($client)['data']);
    }

    public function testAnAnomalyCarriesItsObservationAndNotItsCause(): void
    {
        $client = self::createClient();
        $this->propertyWithData();

        $this->get($client, '/api/v1/anomalies', $this->issue(ApiScope::Read));
        $first = $this->bodyOf($client)['data'][0];

        self::assertSame('battery_low', $first['kind']);
        self::assertSame(['percent' => '9'], $first['observation']);
        self::assertArrayNotHasKey('cause', $first);
    }

    public function testAPostToAReadOnlyEndpointSaysSo(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();

        $this->post($client, '/api/v1/rooms', $this->issue(ApiScope::Read), []);

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $client->getResponse()->getStatusCode());
        self::assertSame('method_not_allowed', $this->bodyOf($client)['error']['code']);
    }

    public function testACommandOverDevicesInsteadOfRooms(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 19.0]);
        $secret = $this->issue(ApiScope::Control);
        $deviceId = $this->bodyOfPath($client, '/api/v1/devices', $secret)['data'][0]['id'];

        $this->post($client, '/api/v1/commands', $secret, [
            'property' => $property->getId(),
            'devices' => [$deviceId],
            'target' => 21.0,
        ]);

        self::assertCount(1, $this->bodyOf($client)['changes']);
    }

    public function testACommandOverNothingIsRefusedWithItsReason(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithRooms();
        $secret = $this->issue(ApiScope::Control);

        $this->post($client, '/api/v1/commands', $secret, [
            'property' => $property->getId(),
            'target' => 21.0,
        ]);
        $preview = $this->bodyOf($client);

        self::assertSame([], $preview['changes']);

        $this->post($client, '/api/v1/commands', $secret, [
            'property' => $property->getId(),
            'target' => 21.0,
            'confirmation' => $preview['confirmation'],
        ]);

        self::assertSame(Response::HTTP_CONFLICT, $client->getResponse()->getStatusCode());
        self::assertSame('nothing_to_do', $this->bodyOf($client)['error']['code']);
    }

    public function testAReadTokenMayNotCreateCommands(): void
    {
        $client = self::createClient();
        $property = $this->propertyWithRooms();

        $this->post($client, '/api/v1/commands', $this->issue(ApiScope::Read), [
            'property' => $property->getId(),
            'rooms' => $this->roomIds($property),
            'target' => 21.0,
        ]);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertSame('forbidden', $this->bodyOf($client)['error']['code']);
    }

    public function testACommandNeedsTwoCalls(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 19.0, 'fake-2' => 19.0]);
        $secret = $this->issue(ApiScope::Control);
        $body = ['property' => $property->getId(), 'rooms' => $this->roomIds($property), 'target' => 21.0];

        $this->post($client, '/api/v1/commands', $secret, $body);
        $preview = $this->bodyOf($client);

        self::assertResponseIsSuccessful();
        self::assertTrue($preview['preview']);
        self::assertCount(2, $preview['changes']);
        self::assertNotSame('', $preview['confirmation']);

        $this->post($client, '/api/v1/commands', $secret, $body + ['confirmation' => $preview['confirmation']]);
        $done = $this->bodyOf($client);

        self::assertSame(Response::HTTP_ACCEPTED, $client->getResponse()->getStatusCode());
        self::assertSame('accepted', $done['status']);
        self::assertCount(2, $done['group']['commands']);
    }

    public function testAConfirmationThatDoesNotFitIsRefused(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $property = $this->propertyWithRooms();
        $this->setTargets(['fake-1' => 19.0, 'fake-2' => 19.0]);
        $secret = $this->issue(ApiScope::Control);

        $this->post($client, '/api/v1/commands', $secret, [
            'property' => $property->getId(),
            'rooms' => $this->roomIds($property),
            'target' => 21.0,
            'confirmation' => 'ausgedacht',
        ]);

        self::assertSame(Response::HTTP_CONFLICT, $client->getResponse()->getStatusCode());
        self::assertSame('preview_stale', $this->bodyOf($client)['error']['code']);
    }

    public function testACommandWithoutAKnownPropertyIsRefused(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();

        $this->post($client, '/api/v1/commands', $this->issue(ApiScope::Control), ['target' => 21.0]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        self::assertSame('unknown_property', $this->bodyOf($client)['error']['code']);
    }

    public function testACommandWithoutATargetIsRefused(): void
    {
        $client = self::createClient();
        $property = $this->propertyWithRooms();

        $this->post($client, '/api/v1/commands', $this->issue(ApiScope::Control), ['property' => $property->getId()]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        self::assertSame('missing_target', $this->bodyOf($client)['error']['code']);
    }

    public function testABodyThatIsNoJsonIsRefused(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();

        $client->request('POST', '/api/v1/commands', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->issue(ApiScope::Control),
            'CONTENT_TYPE' => 'application/json',
        ], content: 'kein JSON');

        self::assertSame(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        self::assertSame('malformed_body', $this->bodyOf($client)['error']['code']);
    }

    public function testAnErrorCarriesNoInternalPathAndNoClassName(): void
    {
        $client = self::createClient();
        $this->propertyWithRooms();

        $this->get($client, '/api/v1/gibtsnicht', $this->issue(ApiScope::Read));
        $body = (string) $client->getResponse()->getContent();

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('/var/www', $body);
        self::assertStringNotContainsString('App\\', $body);
        self::assertStringNotContainsString('Exception', $body);
        self::assertSame('not_found', $this->bodyOf($client)['error']['code']);
    }

    public function testTheDescriptionNamesExactlyTheEndpointsThatExist(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->propertyWithRooms();

        $this->get($client, '/api/v1/openapi.json', $this->issue(ApiScope::Read));
        $description = $this->bodyOf($client);

        $described = [];

        foreach ($description['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $described[] = mb_strtoupper((string) $method).' '.$path;
            }
        }

        sort($described);
        $actual = $this->routedEndpoints();
        sort($actual);

        self::assertSame($actual, $described);
    }

    /**
     * Die lesenden Endpunkte der Schnittstelle.
     *
     * @return list<string>
     */
    public static function readEndpoints(): array
    {
        return [
            '/api/v1/properties',
            '/api/v1/rooms',
            '/api/v1/devices',
            '/api/v1/measurements',
            '/api/v1/statistics',
            '/api/v1/heating-intervals',
            '/api/v1/billing-periods',
            '/api/v1/billing-readings',
            '/api/v1/costs',
            '/api/v1/anomalies',
            '/api/v1/commands',
        ];
    }

    /**
     * Die Endpunkte, die es tatsächlich gibt — aus den Wegweisern.
     *
     * @return list<string>
     */
    private function routedEndpoints(): array
    {
        $found = [];

        foreach ($this->service(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with((string) $name, 'api_') || !str_starts_with($route->getPath(), '/api/v1')) {
                continue;
            }

            $path = (string) preg_replace('#^/api/v1#', '', $route->getPath());

            foreach ($route->getMethods() as $method) {
                $found[] = $method.' '.('' === $path ? '/' : $path);
            }
        }

        return $found;
    }

    /**
     * Von jedem Endpunkt mindestens ein Datensatz — damit die Antwortform geprüft wird und
     * nicht nur eine leere Liste.
     */
    private function propertyWithData(): Property
    {
        $property = $this->propertyWithRooms();
        $room = $this->service(RoomRepository::class)->findFor($property)[0];
        $device = $this->service(SmartHomeDeviceRepository::class)->findForRoom($room)[0];
        $manager = $this->service(EntityManagerInterface::class);
        $moment = $this->now();

        foreach ([0, 5] as $offset) {
            $manager->persist(new Measurement(
                $device,
                $moment->modify(\sprintf('-%d minutes', $offset)),
                MeasurementMetric::Temperature,
                21.0,
            ));
        }

        // 288 Messpunkte sind ein voller Tag im Fünf-Minuten-Takt.
        $manager->persist(new DailyStatistic(
            $moment->modify('-1 day'),
            new StatisticValues(288, '21.50', '20.00', '23.00', '21.00', '22.00'),
            'v1',
            $moment,
            null,
            $room,
        ));

        $started = $moment->modify('-2 hours');
        $this->service(HeatingIntervalRepository::class)->saveAll([new HeatingInterval(
            $device,
            $room,
            new DetectedInterval($started, $started->modify('+1 hour'), DetectionStage::Valve),
            'v1',
        )]);

        $anomaly = new Anomaly($property, AnomalyKind::BatteryLow, FindingSeverity::Notice, $moment, ['percent' => '9']);
        $anomaly->setDevice($device);
        $this->service(AnomalyRepository::class)->save($anomaly);

        $this->billing($property, $room);
        $manager->flush();
        $this->commandFor($property);

        return $property;
    }

    /**
     * Eine Abrechnungsperiode mit Ablesung und Kostenposten.
     */
    private function billing(Property $property, Room $room): void
    {
        $unit = $room->getUnit();
        $period = new BillingPeriod($unit, 'Abrechnung', new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-12-31'));
        $this->service(BillingPeriodRepository::class)->save($period);

        $meter = new MeterDevice($unit, 'HKV-1', MeterKind::HeatCostAllocator);
        $meter->setRoom($room);
        $this->service(MeterDeviceRepository::class)->save($meter);

        $reading = new MeterReading($meter, $period, Quantity::of('412', $meter->getKind()->unit()));
        $reading->setRecordedOn(new \DateTimeImmutable('2025-12-31'));
        $this->service(MeterReadingRepository::class)->save($reading);

        $category = new CostCategory($property, 'Verbrauchskosten', CostKind::Consumption);
        $category->setDistributionKey('70/30');
        $this->service(CostCategoryRepository::class)->save($category);
        $this->service(CostRepository::class)->save(new Cost($period, $category, 'Verbrauchskosten', Money::of('450.00', 'EUR')));
    }

    /**
     * Eine Steueraktion — damit `/commands` etwas zu zeigen hat.
     *
     * Über die Dienste und nicht über einen zweiten Browser: Ein Testlauf startet den Kern
     * genau einmal, und ein zweiter `createClient()` bricht ab.
     */
    private function commandFor(Property $property): void
    {
        $this->setTargets(['fake-1' => 19.0, 'fake-2' => 19.0]);

        $devices = $this->service(SmartHomeDeviceRepository::class)->findForProperty($property);
        $planner = $this->service(ControlPlanner::class);
        $targets = [];

        foreach ($planner->absolute($property, $devices, 21.0)->changes as $change) {
            $targets[(int) $change->device->getId()] = $change->target->value;
        }

        $this->service(HeatingControlService::class)->apply(
            $planner->confirm($devices, $targets, ControlOperation::SetTarget),
            ControlOperation::SetTarget,
            'Prüfstrecke',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOfPath(KernelBrowser $client, string $path, string $secret): array
    {
        $this->get($client, $path, $secret);

        return $this->bodyOf($client);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function issue(ApiScope $scope, ?\DateTimeImmutable $expiresAt = null): string
    {
        return $this->service(ApiTokens::class)->issue('Prüfstrecke', [$scope], $expiresAt)->secret;
    }

    private function get(KernelBrowser $client, string $path, string $secret): void
    {
        $client->request('GET', $path, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$secret]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(KernelBrowser $client, string $path, string $secret, array $body): void
    {
        $client->request('POST', $path, server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$secret,
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOf(KernelBrowser $client): array
    {
        $body = json_decode((string) $client->getResponse()->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    /**
     * @return list<int>
     */
    private function roomIds(Property $property): array
    {
        return array_map(
            static fn (Room $room): int => (int) $room->getId(),
            $this->service(RoomRepository::class)->findFor($property),
        );
    }

    /**
     * @param array<string, float> $targets
     */
    private function setTargets(array $targets): void
    {
        $provider = $this->service(FakeSmartHomeProvider::class);

        foreach ($targets as $externalId => $celsius) {
            $provider->execute(new ControlAction($externalId, Capability::TemperatureWrite, $celsius, 'Vorbereitung'));
        }
    }

    private function propertyWithRooms(): Property
    {
        $property = $this->createProperty('Haus');
        $unit = $this->createUnit($property, 'Wohnung');

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        foreach (['fake-1' => 'Wohnzimmer', 'fake-2' => 'Schlafzimmer'] as $externalId => $name) {
            $room = $this->createRoom($unit, $name);
            $device = $this->service(DeviceDiscovery::class)->adopt($connection, [$externalId => null])[0];
            $this->service(DeviceRooms::class)->place($device, $room);
        }

        self::assertCount(2, $this->service(SmartHomeDeviceRepository::class)->findForProperty($property));

        return $property;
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
