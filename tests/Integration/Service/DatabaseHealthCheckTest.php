<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\DatabaseHealthCheck;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Datenbankprüfung gegen die echte Testdatenbank.
 *
 * Der Unit-Test stellt Verbindung und Fehlerfall nach; hier zeigt sich, dass die im Container
 * verdrahtete Verbindung tatsächlich antwortet.
 */
final class DatabaseHealthCheckTest extends KernelTestCase
{
    public function testTheConfiguredDatabaseAnswers(): void
    {
        self::bootKernel();

        $healthCheck = self::getContainer()->get(DatabaseHealthCheck::class);
        self::assertInstanceOf(DatabaseHealthCheck::class, $healthCheck);

        self::assertTrue($healthCheck->isReachable());
    }
}
