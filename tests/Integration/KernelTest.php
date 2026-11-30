<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Kernel;
use PHPUnit\Framework\TestCase;

/**
 * Der Start der Anwendung: Zeitzone und zulässige Umgebungen.
 *
 * Gerechnet wird in UTC, gleich was die Maschine einstellt. Ein unbekannter `APP_ENV` bricht
 * den Start ab, damit ein Tippfehler nicht still eine falsche Umgebung hochfährt.
 */
final class KernelTest extends TestCase
{
    public function testForcesUtcAsRuntimeTimezone(): void
    {
        date_default_timezone_set('Europe/Berlin');

        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            self::assertSame('UTC', date_default_timezone_get());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testRefusesAnUnknownEnvironment(): void
    {
        $kernel = new Kernel('staging', true);

        $this->expectException(\InvalidArgumentException::class);

        $kernel->boot();
    }
}
