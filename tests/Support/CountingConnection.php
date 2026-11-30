<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * Die Verbindung, die jede Anweisung mitzählt.
 *
 * Eine vorbereitete Anweisung zählt erst bei ihrer Ausführung — vorbereitet und nie
 * ausgeführt hat die Datenbank nichts gekostet.
 */
final class CountingConnection extends AbstractConnectionMiddleware
{
    public function __construct(DriverConnection $connection, private readonly QueryCounter $counter)
    {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new CountingStatement(parent::prepare($sql), $this->counter);
    }

    public function query(string $sql): Result
    {
        $this->counter->count();

        return parent::query($sql);
    }

    public function exec(string $sql): int|string
    {
        $this->counter->count();

        return parent::exec($sql);
    }
}
