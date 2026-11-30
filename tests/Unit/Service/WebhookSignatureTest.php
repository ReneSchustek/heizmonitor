<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\WebhookSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Signatur, mit der ein Empfänger die Herkunft eines Aufrufs prüfen kann.
 *
 * Gegen einen festen Wert geprüft und nicht gegen sich selbst. Ein Test, der die Signatur
 * mit derselben Rechnung nachbildet, bliebe auch dann grün, wenn beide falsch wären — und
 * ein Empfänger, der nach der Beschreibung prüft, käme nie zum Zug.
 *
 * Der Wert unten stammt aus `HMAC-SHA256("1767225600.{...}", "geheim")` und lässt sich mit
 * jedem Werkzeug nachrechnen, das HMAC beherrscht.
 */
#[CoversClass(WebhookSignature::class)]
final class WebhookSignatureTest extends TestCase
{
    /** Mitternacht des 1. Januar 2026 in UTC. */
    private const string MOMENT = '2026-01-01 00:00:00';
    /** Dieselbe Mitternacht als Unix-Zeitstempel; in sie sind die erwarteten Werte unten eingerechnet. */
    private const int TIMESTAMP = 1767225600;

    private const string SECRET = 'geheim';

    public function testTheDigestMatchesAKnownValue(): void
    {
        $body = '{"event":"device.online","id":7}';

        self::assertSame(
            '3f897e973786a0a4b88f9a96c07ee3b46b55808b99326fad5e900f787b443a2e',
            (new WebhookSignature())->digest(self::SECRET, $body, self::TIMESTAMP),
        );
    }

    public function testAnEmptyBodyHasItsOwnKnownValue(): void
    {
        self::assertSame(
            '485fd5e1e0e58aa77e3c90f6a8a1339f2519dab3ccac9a5a7689fe81f9991fe0',
            (new WebhookSignature())->digest(self::SECRET, '{}', self::TIMESTAMP),
        );
    }

    public function testTheHeaderCarriesTimestampAndVersion(): void
    {
        $header = (new WebhookSignature())->sign(self::SECRET, '{}', $this->moment());

        // Der Zeitpunkt steht im Kopf, weil der Empfänger ihn zum Nachrechnen braucht — und
        // weil er einen mitgeschnittenen Aufruf als alt erkennbar macht.
        self::assertSame(
            't=1767225600,v1=485fd5e1e0e58aa77e3c90f6a8a1339f2519dab3ccac9a5a7689fe81f9991fe0',
            $header,
        );
    }

    public function testAnotherSecretGivesAnotherSignature(): void
    {
        $signature = new WebhookSignature();

        self::assertNotSame(
            $signature->digest(self::SECRET, '{}', self::TIMESTAMP),
            $signature->digest('anderes', '{}', self::TIMESTAMP),
        );
    }

    public function testAnotherMomentGivesAnotherSignature(): void
    {
        // Ohne den Zeitpunkt in der Rechnung ließe sich ein alter Aufruf beliebig oft
        // wiederholen, ohne dass der Empfänger es sähe.
        $signature = new WebhookSignature();

        self::assertNotSame(
            $signature->digest(self::SECRET, '{}', self::TIMESTAMP),
            $signature->digest(self::SECRET, '{}', self::TIMESTAMP + 1),
        );
    }

    private function moment(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::MOMENT, new \DateTimeZone('UTC'));
    }
}
