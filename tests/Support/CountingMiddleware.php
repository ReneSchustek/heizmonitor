<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

/**
 * Eine Zwischenschicht, die jede ausgeführte Anweisung mitzählt.
 *
 * Sie läuft nur in der Prüfstrecke. Im Betrieb zählte sie Anweisungen, die niemand
 * ausliest, und läge zwischen der Anwendung und ihrer Datenbank — dort gehört nichts hin,
 * was nicht gebraucht wird.
 */
final readonly class CountingMiddleware implements Middleware
{
    public function __construct(private QueryCounter $counter)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        return new CountingDriver($driver, $this->counter);
    }
}
