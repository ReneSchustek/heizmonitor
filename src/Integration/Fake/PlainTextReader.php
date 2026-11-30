<?php

declare(strict_types=1);

namespace App\Integration\Fake;

use App\Enum\DocumentTextOrigin;
use App\Port\DocumentTextSourceInterface;
use App\Port\Exception\UnexpectedResponseException;

/**
 * Eine Textdatei als Beleg — die einfachste denkbare Quelle.
 *
 * Sie ist keine Nachbildung einer echten Abrechnung, sondern die Möglichkeit, den Weg
 * dahinter zu bauen und zu prüfen, bevor ein einziges PDF gelesen wird. Ihr Text steht
 * bereits da; es gibt nichts zu entpacken und nichts zu erkennen.
 *
 * Registriert ausschließlich in `dev` und `test`.
 */
final readonly class PlainTextReader implements DocumentTextSourceInterface
{
    public const string EXTENSION = '.abrechnung.txt';

    public function supports(string $path): bool
    {
        return str_ends_with(mb_strtolower($path), self::EXTENSION) && is_readable($path);
    }

    public function origin(): DocumentTextOrigin
    {
        return DocumentTextOrigin::Read;
    }

    /**
     * @return list<string>
     */
    public function pages(string $path, int $timeout): array
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw new UnexpectedResponseException('Die Datei ließ sich nicht lesen.', ['file' => basename($path)]);
        }

        return [$content];
    }
}
