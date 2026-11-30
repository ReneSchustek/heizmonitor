<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Anomaly;
use App\Entity\BillingDocument;
use App\Entity\ControlCommandGroup;
use App\Entity\Measurement;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlGroupState;
use App\Enum\DeviceState;
use App\Enum\WebhookEvent;
use App\Service\Api\ApiRepresentation;
use App\Service\WebhookDispatcher;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Erkennt die Ereignisse, über die ein fremdes Programm benachrichtigt wird.
 *
 * An einer Stelle und nicht in jedem Dienst, der schreibt. Dienste, die jeder für sich an
 * ein Ziel denken müssten, sind so vollständig wie die Aufmerksamkeit dessen, der den
 * letzten geschrieben hat. Hier hängt es an Doctrine: Was durch den Datenspeicher geht, geht durch
 * diesen Zuhörer — dieselbe Überlegung wie beim Änderungsprotokoll.
 *
 * Messwerte gehen zusammengefasst hinaus. Eine Abfragerunde schreibt ein Dutzend Werte in
 * einem Schreibvorgang; daraus wird ein Aufruf mit Anzahl und Zeitraum. Je Einzelwert wären
 * es bei einem Fünf-Minuten-Takt über hunderttausend Aufrufe im Jahr.
 *
 * Gesammelt wird in `onFlush`, veröffentlicht in `postFlush`. Was sich geändert hat, weiß
 * nur der erste; die Kennung einer neu angelegten Zeile steht erst nach dem zweiten fest.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class WebhookEventListener implements ResetInterface
{
    /** @var list<array{property: Property, event: WebhookEvent, payload: array<string, mixed>}> */
    private array $pending = [];

    /** Verhindert, dass das Schreiben der Zustellungen sich selbst wieder auslöst. */
    private bool $publishing = false;

    public function __construct(
        private readonly WebhookDispatcher $dispatcher,
        private readonly ApiRepresentation $representation,
    ) {
    }

    public function reset(): void
    {
        $this->pending = [];
        $this->publishing = false;
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->publishing) {
            return;
        }

        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $measurements = [];

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Measurement) {
                $measurements[] = $entity;

                continue;
            }

            $this->rememberInsertion($entity);
        }

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->rememberUpdate($entity, $unitOfWork->getEntityChangeSet($entity));
        }

        $this->rememberMeasurements($measurements);
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->publishing || [] === $this->pending) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];
        $this->publishing = true;

        try {
            foreach ($pending as $entry) {
                $this->dispatcher->publish($entry['property'], $entry['event'], $entry['payload']);
            }
        } finally {
            $this->publishing = false;
        }
    }

    private function rememberInsertion(object $entity): void
    {
        if ($entity instanceof Anomaly) {
            $this->remember($entity->getProperty(), WebhookEvent::AnomalyDetected, $this->representation->anomaly($entity));

            return;
        }

        if ($entity instanceof ControlCommandGroup) {
            $this->remember($entity->getProperty(), WebhookEvent::CommandCreated, ['id' => $entity->getId(), 'reason' => $entity->getReason()]);
        }
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function rememberUpdate(object $entity, array $changes): void
    {
        if ($entity instanceof SmartHomeDevice && isset($changes['state'])) {
            $this->rememberDevice($entity);

            return;
        }

        if ($entity instanceof ControlCommandGroup && isset($changes['state'])) {
            $this->rememberGroup($entity);

            return;
        }

        // Eine Abrechnung gilt als übernommen, sobald sie bestätigt ist — nicht schon beim
        // Einlesen: Bis dahin ist kein Wert verbindlich.
        if ($entity instanceof BillingDocument && isset($changes['state']) && $entity->getState()->isAdopted()) {
            $this->remember($entity->getProperty(), WebhookEvent::BillingImported, [
                'documentId' => $entity->getId(),
                'name' => $entity->getOriginalName(),
            ]);
        }
    }

    private function rememberDevice(SmartHomeDevice $device): void
    {
        $state = $device->getState();

        if (DeviceState::Unknown === $state) {
            return;
        }

        $this->remember(
            $device->getProperty(),
            DeviceState::Present === $state ? WebhookEvent::DeviceOnline : WebhookEvent::DeviceOffline,
            $this->representation->device($device),
        );
    }

    private function rememberGroup(ControlCommandGroup $group): void
    {
        $state = $group->getState();

        if (!$state->isFinished()) {
            return;
        }

        $failed = ControlGroupState::Failed === $state || ControlGroupState::PartiallyFailed === $state;

        $this->remember(
            $group->getProperty(),
            $failed ? WebhookEvent::CommandFailed : WebhookEvent::CommandCompleted,
            ['id' => $group->getId(), 'state' => $state->value, 'reason' => $group->getReason()],
        );
    }

    /**
     * Ein Aufruf je Schreibvorgang, nicht je Messwert.
     *
     * @param list<Measurement> $measurements
     */
    private function rememberMeasurements(array $measurements): void
    {
        if ([] === $measurements) {
            return;
        }

        $byProperty = [];

        foreach ($measurements as $measurement) {
            $property = $measurement->getDevice()->getProperty();
            $key = (int) $property->getId();
            $byProperty[$key]['property'] = $property;
            $byProperty[$key]['moments'][] = $measurement->getMeasuredAt();
        }

        foreach ($byProperty as $entry) {
            $moments = $entry['moments'];
            $this->remember($entry['property'], WebhookEvent::MeasurementCreated, [
                'count' => \count($moments),
                'from' => $this->representation->moment(min($moments)),
                'until' => $this->representation->moment(max($moments)),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function remember(Property $property, WebhookEvent $event, array $payload): void
    {
        $this->pending[] = ['property' => $property, 'event' => $event, 'payload' => $payload];
    }
}
