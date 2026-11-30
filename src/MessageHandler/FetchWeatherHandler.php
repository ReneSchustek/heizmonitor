<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Property;
use App\Message\FetchWeather;
use App\Repository\PropertyRepository;
use App\Service\WeatherService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Holt für jedes aktive Objekt mit Ort die Wetterdaten des Vortags.
 *
 * Ein ausgefallener Wetterdienst beeinträchtigt nichts weiter. Der Fehlschlag steht im
 * Protokoll, und die wetterabhängigen Anzeigen bleiben leer — Messung und Steuerung laufen
 * unverändert.
 *
 * Der Vortag und nicht der laufende Tag: Ein Tagesmittel über einen Tag, der noch läuft,
 * wäre am Abend ein anderes als am Morgen.
 */
#[AsMessageHandler]
final readonly class FetchWeatherHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private WeatherService $weather,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(FetchWeather $message): void
    {
        foreach ($this->properties->findActive() as $property) {
            $this->fetchOne($property);
        }
    }

    private function fetchOne(Property $property): void
    {
        if (!$property->hasLocation()) {
            return;
        }

        $written = $this->weather->fetchYesterday($property);

        if ($written > 0) {
            // Ohne die Koordinaten: Sie sind eine Anschrift.
            $this->logger->info('Wetter für {property}: {days} Tage.', [
                'property' => $property->getName(),
                'days' => $written,
            ]);
        }
    }
}
