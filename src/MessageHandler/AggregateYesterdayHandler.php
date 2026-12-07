<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Property;
use App\Message\AggregateYesterday;
use App\Repository\PropertyRepository;
use App\Service\Aggregation;
use App\ValueObject\PropertyDay;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Verdichtet den Vortag für jedes aktive Objekt.
 *
 * Der Vortag und nicht der laufende Tag: Ein Tageswert über einen Tag, der noch läuft, wäre
 * am Abend ein anderer als am Morgen — und niemand wüsste, welchen er gerade ansieht.
 */
#[AsMessageHandler]
final readonly class AggregateYesterdayHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private Aggregation $aggregation,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(AggregateYesterday $message): void
    {
        $now = $this->clock->now();

        foreach ($this->properties->findBy(['active' => true]) as $property) {
            $this->aggregateOne($property, PropertyDay::yesterday($property, $now));
        }
    }

    private function aggregateOne(Property $property, \DateTimeImmutable $yesterday): void
    {
        $written = $this->aggregation->daily($property, $yesterday);
        $written += $this->aggregation->monthly($property, $yesterday);

        $this->logger->info('Verdichtung für {property} am {day}: {written} Sätze.', [
            'property' => $property->getName(),
            'day' => $yesterday->format('Y-m-d'),
            'written' => $written,
        ]);
    }
}
