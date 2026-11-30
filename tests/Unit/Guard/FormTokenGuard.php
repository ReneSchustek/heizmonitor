<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Findet Controller-Aktionen, die POST annehmen und keine Formularmarke prüfen.
 *
 * Geprüft wird der Weg, nicht nur die Aktion selbst. Viele Aktionen geben an eine
 * gemeinsame Methode weiter, in der das Formular läuft; der Wächter folgt deshalb Aufrufen
 * innerhalb derselben Klasse. Sonst meldete er Aktionen, die geschützt sind — und ein Wächter,
 * der Falsches meldet, wird abgeschaltet.
 *
 * Geschützt heißt: Die Marke wird ausdrücklich geprüft, oder ein Symfony-Formular nimmt die
 * Anfrage entgegen. Formulare prüfen ihre Marke von sich aus.
 */
final class FormTokenGuard
{
    /** Aufrufe, hinter denen eine Prüfung der Marke steht. */
    private const array PROTECTIONS = ['assertCsrfToken(', 'isCsrfTokenValid(', 'handleRequest('];

    /**
     * @return list<string> die Namen der ungeschützten Aktionen
     */
    public function findUnprotected(string $code): array
    {
        $methods = $this->methodsOf($code);
        $findings = [];

        foreach ($methods as $name => $method) {
            if ($method['post'] && !$this->protects($name, $methods, [])) {
                $findings[] = $name;
            }
        }

        return $findings;
    }

    /**
     * Die Methoden der Klasse mit ihrem Rumpf und der Angabe, ob ihre Route POST annimmt.
     *
     * @return array<string, array{post: bool, body: string}>
     */
    private function methodsOf(string $code): array
    {
        preg_match_all(
            '/((?:^[ \t]*#\[.*\][ \t]*\R)*)^[ \t]*(?:public|protected|private)(?:\s+static)?\s+function\s+(\w+)\s*\(/m',
            $code,
            $matches,
            \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE,
        );

        $methods = [];

        foreach ($matches as $index => $match) {
            $bodyStart = (int) $match[0][1] + \strlen($match[0][0]);
            $bodyEnd = isset($matches[$index + 1]) ? (int) $matches[$index + 1][0][1] : \strlen($code);
            $attributes = $match[1][0];

            $methods[$match[2][0]] = [
                'post' => str_contains($attributes, '#[Route(') && str_contains($attributes, "'POST'"),
                'body' => substr($code, $bodyStart, $bodyEnd - $bodyStart),
            ];
        }

        return $methods;
    }

    /**
     * @param array<string, array{post: bool, body: string}> $methods
     * @param list<string>                                    $visited
     */
    private function protects(string $name, array $methods, array $visited): bool
    {
        if (!isset($methods[$name]) || \in_array($name, $visited, true)) {
            return false;
        }

        $body = $methods[$name]['body'];

        foreach (self::PROTECTIONS as $protection) {
            if (str_contains($body, $protection)) {
                return true;
            }
        }

        preg_match_all('/\$this->(\w+)\(/', $body, $calls);

        foreach ($calls[1] as $callee) {
            if ($this->protects($callee, $methods, [...$visited, $name])) {
                return true;
            }
        }

        return false;
    }
}
