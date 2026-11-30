<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Der Treiber, der seine Verbindungen mitzählen lässt.
 */
final class CountingDriver extends AbstractDriverMiddleware
{
    public function __construct(Driver $driver, private readonly QueryCounter $counter)
    {
        parent::__construct($driver);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function connect(array $params): DriverConnection
    {
        return new CountingConnection(parent::connect($params), $this->counter);
    }
}
