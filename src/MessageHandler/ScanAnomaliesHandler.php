<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Property;
use App\Message\ScanAnomalies;
use App\Repository\PropertyRepository;
use App\Service\AnomalyScan;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Prüft jedes aktive Objekt auf Auffälligkeiten.
 *
 * Der Lauf ändert nichts außer den Auffälligkeiten selbst. Er misst nicht, steuert nicht
 * und rechnet keine Kennzahl neu.
 *
 * Gemeldet wird nur, was neu ist. Ein Protokolleintrag je Lauf ergäbe alle fünf Minuten eine
 * Zeile, in der nichts steht.
 */
#[AsMessageHandler]
final readonly class ScanAnomaliesHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private AnomalyScan $scan,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ScanAnomalies $message): void
    {
        foreach ($this->properties->findActive() as $property) {
            $this->scanOne($property, $message->liveOnly);
        }
    }

    private function scanOne(Property $property, bool $liveOnly): void
    {
        $created = $this->scan->run($property, $liveOnly);

        if ($created > 0) {
            $this->logger->info('Auffälligkeiten für {property}: {count} neu.', [
                'property' => $property->getName(),
                'count' => $created,
            ]);
        }
    }
}
