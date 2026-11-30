<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Findet ein erzeugtes Anwendungsgeheimnis in einer Umgebungsdatei.
 *
 * Ein Platzhalter und ein echter Wert sehen in einer `.env`-Datei gleich harmlos aus.
 * Der Unterschied ist die Form: Ein erzeugtes Geheimnis ist eine lange Hexfolge — so, wie
 * `openssl rand -hex` und `bin2hex(random_bytes())` sie liefern. Ein Platzhalter ist ein
 * lesbares Wort.
 *
 * Die Fundstelle nennt Zeile und Namen, nie den Wert: Ein Wächter, der ein Geheimnis in die
 * Ausgabe der Prüfstrecke schreibt, trüge es genau dorthin, wo es nicht hingehört.
 */
final class EnvironmentSecretGuard
{
    /** Ab dieser Länge ist eine Hexfolge ein erzeugter Wert und kein Platzhalter. */
    private const int GENERATED_LENGTH = 32;

    /**
     * @return list<string> je Fundstelle „Zeile N: NAME"
     */
    public function findSecrets(string $content): array
    {
        $pattern = '/^\s*(?<name>APP_SECRET)\s*=\s*["\']?[0-9a-f]{'.self::GENERATED_LENGTH.',}["\']?\s*$/mi';
        preg_match_all($pattern, $content, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $findings = [];

        foreach ($matches as $match) {
            $line = substr_count(substr($content, 0, (int) $match[0][1]), "\n") + 1;
            $findings[] = \sprintf('Zeile %d: %s', $line, $match['name'][0]);
        }

        return $findings;
    }
}
