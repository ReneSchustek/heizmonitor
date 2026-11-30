<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\DatabaseHealthCheck;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Die Erreichbarkeitsprüfung der Datenbank.
 *
 * Ein Fehler der Verbindung wird protokolliert und als „nicht erreichbar" gemeldet. Eine
 * Ausnahme bekäme der Aufrufer nie zu sehen, der nur die Antwort ja oder nein braucht.
 */
#[CoversClass(DatabaseHealthCheck::class)]
final class DatabaseHealthCheckTest extends TestCase
{
    public function testReportsAReachableDatabase(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willReturn(self::createStub(Result::class));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $healthCheck = new DatabaseHealthCheck($connection, $logger);

        self::assertTrue($healthCheck->isReachable());
    }

    public function testReportsAnUnreachableDatabaseAndLogsTheFailure(): void
    {
        $failure = new class('Verbindung abgelehnt') extends \RuntimeException implements DbalException {};

        $connection = self::createStub(Connection::class);
        $connection->method('executeQuery')->willThrowException($failure);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with(self::isString(), ['exception' => $failure]);

        $healthCheck = new DatabaseHealthCheck($connection, $logger);

        self::assertFalse($healthCheck->isReachable());
    }
}
