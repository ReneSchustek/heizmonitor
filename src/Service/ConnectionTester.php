<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeConnection;
use App\Port\Dto\ConnectionCheck;
use App\Repository\SmartHomeConnectionRepository;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Prüft eine Verbindung und schreibt das Ergebnis an ihr fest.
 *
 * Der Zustand entsteht hier und nicht in der Oberfläche. Ob eine Verbindung als in
 * Ordnung oder als gestört gilt, hängt an derselben Stelle, an der auch der Zeitplan sie
 * anfasst — sonst hätten Schaltfläche und Hintergrundlauf zwei verschiedene Meinungen
 * darüber, wie es um dieselbe Anlage steht.
 */
#[WithMonologChannel('polling')]
final readonly class ConnectionTester
{
    public function __construct(
        private ProviderRegistry $providers,
        private ConnectionRetry $retry,
        private SettingService $settings,
        private SmartHomeConnectionRepository $smartHomeConnections,
        private LoggerInterface $logger,
    ) {
    }

    public function test(SmartHomeConnection $connection): ConnectionCheck
    {
        $provider = $this->providers->for($connection);
        $check = $this->retry->run(
            static fn (): ConnectionCheck => $provider->testConnection(),
            $this->settings->getInt('connection.retries'),
            $this->settings->getInt('connection.retry_delay'),
        );

        $this->record($connection, $check);

        return $check;
    }

    private function record(SmartHomeConnection $connection, ConnectionCheck $check): void
    {
        if ($check->successful) {
            $connection->succeeded($check->checkedAt);
        } else {
            $connection->failed($check->message, max(1, $this->settings->getInt('connection.failure_limit')));

            // Protokolliert wird, was zur Fehlersuche taugt: Zeitpunkt, Verbindung, Art des
            // Fehlers. Zugangsdaten und Sitzungskennung gehören zu keiner Fehlersuche —
            // sie stehen deshalb in keinem Eintrag.
            $this->logger->warning('Die Verbindung {connection} ist gescheitert: {reason}', [
                'connection' => $connection->getName(),
                'kind' => $connection->getProviderKind(),
                'reason' => $check->message,
                'failures' => $connection->getConsecutiveFailures(),
                'state' => $connection->getState()->value,
            ]);
        }

        $this->smartHomeConnections->save($connection);
    }
}
