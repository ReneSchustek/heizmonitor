<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Port\Exception\UnexpectedResponseException;

/**
 * Die Antwort auf die Anmeldeaufforderung der Box.
 *
 * Zwei Verfahren, und welches gilt, sagt die Aufforderung selbst:
 *
 * - Beginnt sie mit `2$`, folgt ein PBKDF2-Muster mit zwei Runden. Es ist das neuere und
 *   das deutlich stärkere.
 * - Andernfalls das alte MD5-Muster. Es ist schwach, aber ältere Boxen können nichts
 *   anderes — und eine Anwendung, die sie deshalb aussperrt, hilft niemandem.
 *
 * Das Kennwort verlässt diese Klasse nicht. Weitergegeben wird nur die Antwort, aus der
 * es sich nicht zurückrechnen lässt.
 */
final class FritzChallenge
{
    /** Kennzeichen des neueren Verfahrens am Anfang der Aufforderung. */
    private const string PBKDF2_PREFIX = '2$';

    public static function answer(string $challenge, #[\SensitiveParameter] string $password): string
    {
        return str_starts_with($challenge, self::PBKDF2_PREFIX)
            ? self::answerPbkdf2($challenge, $password)
            : self::answerMd5($challenge, $password);
    }

    private static function answerPbkdf2(string $challenge, #[\SensitiveParameter] string $password): string
    {
        // Aufbau: `2$Runden$Salz$Runden$Salz`, also fünf Teile.
        $parts = explode('$', $challenge);

        if (5 !== \count($parts)) {
            throw new UnexpectedResponseException('Die Aufforderung der Box ist unvollständig.', ['parts' => \count($parts)]);
        }

        [, $firstRounds, $firstSalt, $secondRounds, $secondSalt] = $parts;

        $first = hash_pbkdf2('sha256', $password, self::binary($firstSalt), self::rounds($firstRounds), 0, true);
        $second = hash_pbkdf2('sha256', $first, self::binary($secondSalt), self::rounds($secondRounds), 0, true);

        return $secondSalt.'$'.bin2hex($second);
    }

    /**
     * Das alte Verfahren rechnet über die UTF-16-Darstellung von Aufforderung und Kennwort.
     * Ohne die Umschrift stimmt der Wert für jedes Kennwort mit Umlaut nicht.
     */
    private static function answerMd5(string $challenge, #[\SensitiveParameter] string $password): string
    {
        $encoded = mb_convert_encoding($challenge.'-'.$password, 'UTF-16LE', 'UTF-8');

        return $challenge.'-'.md5($encoded);
    }

    /**
     * Die Rundenzahl kommt von der Box und wird nicht geglaubt: Null Runden hieße
     * ungehashtes Kennwort, ein negativer Wert bräche den Aufruf.
     *
     * @return int<1, max>
     */
    private static function rounds(string $value): int
    {
        $rounds = (int) $value;

        if ($rounds < 1) {
            throw new UnexpectedResponseException('Die Aufforderung der Box nennt keine brauchbare Rundenzahl.', ['rounds' => $value]);
        }

        return $rounds;
    }

    private static function binary(string $hex): string
    {
        $binary = @hex2bin($hex);

        if (false === $binary) {
            throw new UnexpectedResponseException('Die Aufforderung der Box enthält kein gültiges Salz.');
        }

        return $binary;
    }
}
