<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Findet Klassen, Schnittstellen, Traits und Enums ohne PHPDoc-Kopf.
 *
 * Gelesen wird über den Tokenizer, weil ein Textmuster an mehrzeiligen Attributen zwischen Kopf
 * und Typ scheitert und `Foo::class` oder eine anonyme Klasse für einen Typ hielte. Ein `//` über
 * dem Typ zählt nicht: Er erreicht weder die Werkzeuge noch den Leser, der den Typ nachschlägt.
 */
final class TypeHeadGuard
{
    /**
     * Was zwischen Kopf und Schlüsselwort stehen darf, ohne dass der Kopf seinen Typ verliert.
     * Ein `//` gehört dazu: Es erklärt oft das Attribut, unter dem es steht.
     *
     * @var list<int>
     */
    private const array TRANSPARENT_TOKENS = [\T_WHITESPACE, \T_COMMENT, \T_FINAL, \T_ABSTRACT, \T_READONLY];

    /** @var list<int> */
    private const array TYPE_KEYWORDS = [\T_CLASS, \T_INTERFACE, \T_TRAIT, \T_ENUM];

    /**
     * @return list<string> je Typ ohne Kopf eine Zeile „Zeile N: Name"
     */
    public function findTypesWithoutHead(string $source): array
    {
        $tokens = \PhpToken::tokenize($source);
        $findings = [];

        foreach ($tokens as $index => $token) {
            if (!$token->is(self::TYPE_KEYWORDS)) {
                continue;
            }

            $name = $this->nameAfter($tokens, $index);

            if (null === $name || $this->hasHead($tokens, $index)) {
                continue;
            }

            $findings[] = \sprintf('Zeile %d: %s', $token->line, $name);
        }

        return $findings;
    }

    /**
     * Der Name des Typs; `null` bei `Foo::class` und bei `new class`, die keinen Typ deklarieren.
     *
     * @param array<int, \PhpToken> $tokens
     */
    private function nameAfter(array $tokens, int $keyword): ?string
    {
        $next = $keyword + 1;

        while ($tokens[$next]->is(\T_WHITESPACE)) {
            ++$next;
        }

        return $tokens[$next]->is(\T_STRING) ? $tokens[$next]->text : null;
    }

    /**
     * Läuft vom Schlüsselwort rückwärts über Modifizierer und Attribute bis zum Kopf.
     *
     * @param array<int, \PhpToken> $tokens
     */
    private function hasHead(array $tokens, int $keyword): bool
    {
        $index = $keyword - 1;

        while ($index >= 0) {
            $token = $tokens[$index];

            if ($token->is(self::TRANSPARENT_TOKENS)) {
                --$index;
                continue;
            }

            if (!$token->is(']')) {
                return $token->is(\T_DOC_COMMENT);
            }

            $index = $this->beforeAttribute($tokens, $index);
        }

        return false;
    }

    /**
     * Springt über ein Attribut hinweg; verschachtelte Klammern kommen in dessen Argumenten vor.
     *
     * @param array<int, \PhpToken> $tokens
     */
    private function beforeAttribute(array $tokens, int $closing): int
    {
        $depth = 1;
        $index = $closing - 1;

        while ($index >= 0 && $depth > 0) {
            if ($tokens[$index]->is(']')) {
                ++$depth;
            } elseif ($tokens[$index]->is(['[', \T_ATTRIBUTE])) {
                --$depth;
            }

            --$index;
        }

        return $index;
    }
}
