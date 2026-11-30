<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * Sperrspeicher, der mitzählt, wie oft eine Sperre verlängert wurde.
 *
 * Dass eine Sperre über einen langen Lauf hält, ließe sich sonst nur mit echtem Warten prüfen.
 */
final class CountingLockStore extends InMemoryStore
{
    public int $renewals = 0;

    public function putOffExpiration(Key $key, float $ttl): void
    {
        ++$this->renewals;

        parent::putOffExpiration($key, $ttl);
    }
}
