<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Clock\ClockInterface;

/**
 * Eine Uhr, die bei jeder Frage weiterläuft.
 *
 * Für Prüfungen von Zeitgrenzen: Eine gestellte Uhr steht still, und eine echte macht die
 * Prüfung von der Geschwindigkeit des Rechners abhängig. Diese hier springt bei jedem
 * Blick um einen festen Betrag weiter — damit ist eine Zeitüberschreitung so
 * vorhersagbar wie jede andere Bedingung.
 */
final class AdvancingClock implements ClockInterface
{
    private \DateTimeImmutable $now;

    public function __construct(string $start, private readonly int $stepSeconds)
    {
        $this->now = new \DateTimeImmutable($start, new \DateTimeZone('UTC'));
    }

    public function now(): \DateTimeImmutable
    {
        $answer = $this->now;
        $this->now = $this->now->modify(\sprintf('+%d seconds', $this->stepSeconds));

        return $answer;
    }

    public function sleep(float|int $seconds): void
    {
        $this->now = $this->now->modify(\sprintf('+%d seconds', (int) $seconds));
    }

    public function withTimeZone(\DateTimeZone|string $timezone): static
    {
        $clone = clone $this;
        $clone->now = $this->now->setTimezone($timezone instanceof \DateTimeZone ? $timezone : new \DateTimeZone($timezone));

        return $clone;
    }
}
