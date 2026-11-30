<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Log\AbstractLogger;

/**
 * Ein Protokoll, das nichts schreibt, sondern behält.
 *
 * Damit lässt sich prüfen, dass eine Stelle sich meldet — und ebenso, dass in der Meldung
 * kein Geheimnis steht.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    private array $entries = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->entries[] = [
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => $context,
        ];
    }

    /**
     * @return list<array{level: string, message: string, context: array<string, mixed>}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function everythingWritten(): string
    {
        $parts = [];

        foreach ($this->entries as $entry) {
            $parts[] = $entry['message'].' '.json_encode($entry['context'], \JSON_THROW_ON_ERROR);
        }

        return implode("\n", $parts);
    }
}
