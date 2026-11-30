<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Tag im Verlauf: wie viele Auffälligkeiten an ihm begannen.
 */
final readonly class AnomalyDay
{
    public function __construct(
        public \DateTimeImmutable $day,
        public int $count,
    ) {
    }
}
