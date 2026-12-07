<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Setzt die Kennung, die sonst die Datenbank vergibt — für Prüfungen ohne Datenbank.
 */
trait AssignsIds
{
    private function assignId(object $entity, int $id): void
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, $id);
    }
}
