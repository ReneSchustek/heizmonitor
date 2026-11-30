<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\Anomaly;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Enum\MeasurementMetric;
use App\Enum\WebhookEvent;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\AnomalyRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Tests\Support\CreatesStructure;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Erkennung der Ereignisse, über die ein fremdes Programm benachrichtigt wird.
 *
 * Messwerte gehen zusammengefasst hinaus. Das ist die Zusage, auf die es hier ankommt:
 * Bei einem Fünf-Minuten-Takt und einem Dutzend Geräten wären es sonst über hunderttausend
 * Aufrufe im Jahr — für eine Auskunft, die sich in einem Aufruf je Runde sagen lässt.
 *
 * Ohne Ziel geschieht nichts. Wer keine Webhooks führt, merkt von der ganzen Sache nur
 * eine Abfrage je Schreibvorgang.
 */
final class WebhookEventListenerTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Room $room;

    private SmartHomeDevice $device;

    public function testAWholeRoundOfMeasurementsBecomesOneCall(): void
    {
        $webhook = $this->target();
        $this->writeMeasurements(12);

        $deliveries = $this->deliveriesOf($webhook, WebhookEvent::MeasurementCreated);

        self::assertCount(1, $deliveries);
        self::assertSame(12, $deliveries[0]->getPayload()['count']);
    }

    public function testTheSummaryNamesTheSpanItCovers(): void
    {
        $webhook = $this->target();
        $this->writeMeasurements(3);

        $payload = $this->deliveriesOf($webhook, WebhookEvent::MeasurementCreated)[0]->getPayload();

        self::assertNotSame($payload['from'], $payload['until']);
        self::assertStringEndsWith('+00:00', (string) $payload['from']);
    }

    public function testAnAnomalyBecomesItsOwnCall(): void
    {
        $webhook = $this->target();

        $entity = new Anomaly(
            $this->property,
            AnomalyKind::BatteryLow,
            FindingSeverity::Notice,
            $this->now(),
            ['percent' => '9'],
        );
        $entity->setDevice($this->device);
        $this->service(AnomalyRepository::class)->save($entity);

        $deliveries = $this->deliveriesOf($webhook, WebhookEvent::AnomalyDetected);

        self::assertCount(1, $deliveries);
        self::assertSame('battery_low', $deliveries[0]->getPayload()['kind']);
    }

    public function testADeviceThatGoesMissingIsReported(): void
    {
        $webhook = $this->target();

        $this->device->notReported();
        $this->service(SmartHomeDeviceRepository::class)->save($this->device);

        self::assertCount(1, $this->deliveriesOf($webhook, WebhookEvent::DeviceOffline));
        self::assertCount(0, $this->deliveriesOf($webhook, WebhookEvent::DeviceOnline));
    }

    public function testATargetThatDoesNotSubscribeGetsNothing(): void
    {
        $webhook = $this->target([WebhookEvent::BillingImported]);
        $this->writeMeasurements(4);

        self::assertCount(0, $this->service(WebhookDeliveryRepository::class)->findForWebhook($webhook));
    }

    public function testWithoutATargetNothingIsWritten(): void
    {
        $this->prepare();
        $this->writeMeasurements(4);

        self::assertSame([], $this->service(WebhookDeliveryRepository::class)->findBy([]));
    }

    /**
     * @param list<WebhookEvent> $events
     */
    private function target(array $events = []): Webhook
    {
        $this->prepare();

        $webhook = new Webhook($this->property, 'Hausautomation', 'https://example.org/ereignis', $this->now());
        $webhook->setEvents([] === $events ? WebhookEvent::all() : $events);
        $this->service(WebhookRepository::class)->save($webhook);

        return $webhook;
    }

    /**
     * @return list<WebhookDelivery>
     */
    private function deliveriesOf(Webhook $webhook, WebhookEvent $event): array
    {
        return array_values(array_filter(
            $this->service(WebhookDeliveryRepository::class)->findForWebhook($webhook),
            static fn (WebhookDelivery $delivery): bool => $delivery->getEvent() === $event,
        ));
    }

    private function writeMeasurements(int $count): void
    {
        $manager = $this->service(EntityManagerInterface::class);
        $moment = $this->now();

        for ($index = 0; $index < $count; ++$index) {
            $manager->persist(new Measurement(
                $this->device,
                $moment->modify(\sprintf('+%d minutes', $index)),
                MeasurementMetric::Temperature,
                20.0 + $index / 10,
            ));
        }

        // Ein Schreibvorgang für die ganze Runde — genau so schreibt die Abfrage.
        $manager->flush();
    }

    private function prepare(): void
    {
        self::bootKernel();
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Wohnzimmer');

        $connection = new SmartHomeConnection($this->property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $this->device = $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null])[0];
        $this->service(DeviceRooms::class)->place($this->device, $this->room);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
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
