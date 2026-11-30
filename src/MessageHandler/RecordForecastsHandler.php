<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Property;
use App\Message\RecordForecasts;
use App\Repository\PropertyRepository;
use App\Service\ForecastDiary;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Schreibt die Hochrechnung jedes aktiven Objekts mit.
 *
 * Täglich und nicht nur an drei Stichtagen: Welcher Tag ein Drittel der Periode erreicht,
 * hängt an der Periode. Der Lauf prüft das selbst und schreibt nur, wenn ein Punkt neu
 * erreicht ist.
 */
#[AsMessageHandler]
final readonly class RecordForecastsHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private ForecastDiary $diary,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RecordForecasts $message): void
    {
        foreach ($this->properties->findActive() as $property) {
            $this->recordOne($property);
        }
    }

    private function recordOne(Property $property): void
    {
        $written = $this->diary->record($property);

        if (0 === $written) {
            return;
        }

        $this->logger->info('Prognosetagebuch für {property}: {written} Einträge.', [
            'property' => $property->getName(),
            'written' => $written,
        ]);
    }
}
