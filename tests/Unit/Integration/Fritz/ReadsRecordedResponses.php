<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Die aufgezeichneten Antworten einer Anlage.
 *
 * Sie liegen als Dateien und nicht als Zeichenketten im Test: So steht dieselbe Antwort
 * mehreren Tests zur Verfügung, und sie bleibt lesbar wie das, was sie ist — eine
 * Aufzeichnung.
 */
trait ReadsRecordedResponses
{
    private static function recorded(string $name, int $status = 200): MockResponse
    {
        $path = \dirname(__DIR__, 3).'/Fixtures/Fritz/'.$name;
        $content = file_get_contents($path);

        if (false === $content) {
            throw new \RuntimeException(\sprintf('Die Aufzeichnung "%s" fehlt.', $name));
        }

        return new MockResponse($content, ['http_code' => $status]);
    }
}
