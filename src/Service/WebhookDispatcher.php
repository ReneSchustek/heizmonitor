<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Enum\WebhookEvent;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Stellt ein Ereignis in die Schlange — für jedes Ziel, das es abonniert hat.
 *
 * Es geht nicht sofort hinaus. Ein Ereignis entsteht mitten in einem Lauf, der etwas
 * anderes tut: einer Abfragerunde, einem Import, einer Steueraktion. Ein nicht erreichbarer
 * Empfänger hielte diesen Lauf auf: Bei zehn Sekunden Zeitlimit (Vorgabe) je Ziel würde aus
 * einer Abfrage mit sechs toten Zielen eine Minute Wartezeit.
 *
 * Was in der Schlange steht, überlebt einen Neustart. Eine Zustellung, die nur im
 * Arbeitsspeicher geplant war, verschwindet mit ihm — und niemand erfährt, dass sie ausblieb.
 *
 * Ein Ereignis ohne Ziel kostet eine Abfrage und sonst nichts. Wer keine Webhooks führt,
 * merkt von dieser Klasse nichts.
 */
final readonly class WebhookDispatcher
{
    public function __construct(
        private WebhookRepository $webhooks,
        private WebhookDeliveryRepository $deliveries,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Legt für jedes abonnierte Ziel eine Zustellung an.
     *
     * @param array<string, mixed> $payload
     *
     * @return int wie viele Ziele es betrifft
     */
    public function publish(Property $property, WebhookEvent $event, array $payload): int
    {
        $moment = $this->clock->now();
        $planned = [];

        foreach ($this->webhooks->findListeningTo($property, $event) as $webhook) {
            $planned[] = new WebhookDelivery($webhook, $event, $payload, $moment);
        }

        $this->deliveries->saveAll($planned);

        return \count($planned);
    }

    /**
     * Eine einzelne Zustellung für ein bestimmtes Ziel — die Testauslösung.
     *
     * Sie geht auch an ein abgeschaltetes Ziel nicht vorbei: Wer prüfen will, ob es wieder
     * geht, schaltet es vorher ein. Sonst hieße ein erfolgreicher Test nichts.
     *
     * @param array<string, mixed> $payload
     */
    public function publishTo(Webhook $webhook, WebhookEvent $event, array $payload): WebhookDelivery
    {
        $delivery = new WebhookDelivery($webhook, $event, $payload, $this->clock->now());
        $this->deliveries->save($delivery);

        return $delivery;
    }
}
