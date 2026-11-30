<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\UpdateHeatingIntervals;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\HeatingIntervals;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Schreibt die Heizintervalle der Geräte einer Verbindung fort.
 *
 * Gerechnet wird nur der zurückliegende Tag: Was älter ist, hat sich nicht geändert — und
 * wenn doch, ist die Neuberechnung von Hand der richtige Weg.
 */
#[AsMessageHandler]
final readonly class UpdateHeatingIntervalsHandler
{
    public function __construct(
        private SmartHomeConnectionRepository $connections,
        private SmartHomeDeviceRepository $devices,
        private HeatingIntervals $intervals,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(UpdateHeatingIntervals $message): void
    {
        $connection = $this->connections->find($message->connectionId);

        if (null === $connection) {
            // Die Verbindung ist zwischen Auftrag und Verarbeitung entfernt worden. Es
            // gibt nur nichts mehr zu tun.
            return;
        }

        $written = 0;

        foreach ($this->devices->findFor($connection) as $device) {
            $written += $this->intervals->refresh($device);
        }

        $this->logger->info('Heizintervalle der Verbindung {connection} fortgeschrieben: {written} im letzten Tag.', [
            'connection' => $connection->getName(),
            'written' => $written,
        ]);
    }
}
