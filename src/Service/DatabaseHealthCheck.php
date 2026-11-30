<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;

/**
 * Ob die Datenbank antwortet.
 *
 * Eine echte Abfrage und kein Ping. Eine bestehende Verbindung sagt nichts darüber, ob
 * die Datenbank noch Anweisungen annimmt; `SELECT 1` sagt es.
 */
#[WithMonologChannel('app')]
final readonly class DatabaseHealthCheck
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function isReachable(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (DbalException $exception) {
            $this->logger->error('Die Datenbank ist nicht erreichbar.', ['exception' => $exception]);

            return false;
        }
    }
}
