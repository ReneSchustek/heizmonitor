<?php

declare(strict_types=1);

namespace App\Tests\Unit\Port;

use App\Enum\Capability;
use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\IntegrationException;
use App\Port\Exception\MissingCapabilityException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\TimeoutException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Die Unterscheidung, auf die es ankommt: Wiederholen oder aufgeben.
 *
 * Wer beides gleich behandelt, baut entweder eine Anwendung, die bei jedem Netzhusten
 * aufgibt, oder eine, die sich mit zwanzig Anmeldeversuchen selbst aussperrt.
 */
final class IntegrationExceptionTest extends TestCase
{
    #[DataProvider('retryable')]
    public function testATemporaryProblemIsWorthASecondTry(IntegrationException $exception): void
    {
        self::assertTrue($exception->isRetryable());
    }

    #[DataProvider('final')]
    public function testAPermanentProblemIsNot(IntegrationException $exception): void
    {
        self::assertFalse($exception->isRetryable());
    }

    public function testTheContextTravelsWithTheException(): void
    {
        $exception = new NotReachableException('Nicht erreichbar.', ['host' => 'box.example.org', 'attempt' => 2]);

        self::assertSame(['host' => 'box.example.org', 'attempt' => 2], $exception->context());
    }

    public function testAMissingCapabilityNamesDeviceAndCapability(): void
    {
        $exception = MissingCapabilityException::for('device-1', Capability::TemperatureWrite);

        self::assertSame(['device' => 'device-1', 'capability' => 'temperature.write'], $exception->context());
        self::assertStringContainsString('temperature.write', $exception->getMessage());
    }

    /**
     * @return iterable<string, array{IntegrationException}>
     */
    public static function retryable(): iterable
    {
        yield 'nicht erreichbar' => [new NotReachableException('Nicht erreichbar.')];
        yield 'Zeit abgelaufen' => [new TimeoutException('Zu langsam.')];
    }

    /**
     * @return iterable<string, array{IntegrationException}>
     */
    public static function final(): iterable
    {
        yield 'Anmeldung gescheitert' => [new AuthenticationFailedException('Kennwort stimmt nicht.')];
        yield 'unerwartete Antwort' => [new UnexpectedResponseException('Feld fehlt.')];
        yield 'Fähigkeit fehlt' => [MissingCapabilityException::for('device-1', Capability::SwitchWrite)];
    }
}
