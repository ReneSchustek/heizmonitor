<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PruneExpiredMeasurements;
use App\Repository\PropertyRepository;
use App\Service\MeasurementPruner;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Löscht abgelaufene Rohdaten, sofern die Verdichtung vorliegt.
 *
 * Eine Weigerung ist kein Fehlschlag der Nachricht: Sie wird protokolliert, und der nächste
 * Lauf versucht es wieder. Eine geworfene Ausnahme landete dagegen in der Fehlerablage und
 * bliebe dort liegen.
 */
#[AsMessageHandler]
final readonly class PruneExpiredMeasurementsHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private MeasurementPruner $pruner,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PruneExpiredMeasurements $message): void
    {
        foreach ($this->properties->findAll() as $property) {
            $result = $this->pruner->prune($property);

            if (!$result->successful) {
                $this->logger->warning('Löschlauf für {property} abgelehnt: Für {days} Tage fehlt die Verdichtung.', [
                    'property' => $property->getName(),
                    'days' => $result->missingDays,
                ]);
            }
        }
    }
}
