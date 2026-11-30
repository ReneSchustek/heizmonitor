<?php

declare(strict_types=1);

namespace App\Tests\Unit\Monolog;

use App\Monolog\SecretScrubbingProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Der Filter, der Geheimnisse aus dem Protokoll nimmt.
 *
 * Erkannt wird am Namen des Feldes: Einem Wert sieht man nicht an, ob er geheim ist, einem
 * Feldnamen schon.
 */
#[CoversClass(SecretScrubbingProcessor::class)]
final class SecretScrubbingProcessorTest extends TestCase
{
    public function testRemovesAPasswordFromTheContext(): void
    {
        $scrubbed = $this->scrub(['password' => 'ein-langes-kennwort', 'account' => 'wer@example.org']);

        self::assertSame('[entfernt]', $scrubbed['password']);
        self::assertSame('wer@example.org', $scrubbed['account']);
    }

    public function testCatchesTheFieldWhateverItIsCalled(): void
    {
        $scrubbed = $this->scrub([
            'newPassword' => 'x',
            'API_KEY' => 'y',
            'totpSecret' => 'z',
            'authorization_token' => 'w',
        ]);

        self::assertSame(['[entfernt]', '[entfernt]', '[entfernt]', '[entfernt]'], array_values($scrubbed));
    }

    public function testReachesIntoNestedValues(): void
    {
        $scrubbed = $this->scrub(['request' => ['body' => ['kennwort' => 'geheim', 'name' => 'offen']]]);

        self::assertIsArray($scrubbed['request']);
        self::assertSame(['kennwort' => '[entfernt]', 'name' => 'offen'], $scrubbed['request']['body']);
    }

    public function testLeavesHarmlessFieldsAlone(): void
    {
        $scrubbed = $this->scrub(['statusCode' => 500, 'duration' => 1.5, 'ok' => false]);

        self::assertSame(['statusCode' => 500, 'duration' => 1.5, 'ok' => false], $scrubbed);
    }

    public function testStopsAtACertainDepth(): void
    {
        // Ein Eintrag, der sich beliebig tief schachtelt, darf den Filter nicht in eine
        // endlose Wanderung schicken.
        $deep = ['password' => 'ganz-unten'];

        for ($level = 0; $level < 10; ++$level) {
            $deep = ['nested' => $deep];
        }

        // Und was dort unten liegt, erreicht das Protokoll nicht.
        self::assertStringNotContainsString('ganz-unten', (string) json_encode($this->scrub($deep)));
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function scrub(array $context): array
    {
        $record = new LogRecord(
            new \DateTimeImmutable('2026-08-30T10:00:00+00:00'),
            'app',
            Level::Info,
            'Eine Meldung',
            $context,
        );

        return (new SecretScrubbingProcessor())($record)->context;
    }
}
