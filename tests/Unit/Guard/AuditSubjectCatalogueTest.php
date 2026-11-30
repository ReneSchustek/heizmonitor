<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Jeder Gegenstand des Änderungsprotokolls hat einen Namen in beiden Sprachen.
 *
 * Die Vorlage setzt den Schlüssel erst zur Laufzeit zusammen, deshalb findet die Prüfung des
 * Katalogs ihn nicht. Eine neue Entität mit `#[Auditable]` stünde sonst als roher Schlüssel im
 * Protokoll und im Filter.
 */
final class AuditSubjectCatalogueTest extends TestCase
{
    public function testEverySubjectHasAName(): void
    {
        $subjects = self::subjects();
        // Ein falscher Pfad oder ein geändertes Attribut ergäbe null Treffer und ein leeres Grün.
        self::assertContains('anomaly', $subjects);

        foreach (['de', 'en'] as $language) {
            $catalogue = Yaml::parseFile(\dirname(__DIR__, 3).'/translations/messages.'.$language.'.yaml');
            self::assertIsArray($catalogue);
            self::assertIsArray($catalogue['audit']);
            self::assertIsArray($catalogue['audit']['subject']);

            self::assertSame([], array_values(array_diff($subjects, array_keys($catalogue['audit']['subject']))), $language);
        }
    }

    /**
     * @return list<string>
     */
    private static function subjects(): array
    {
        $found = [];

        foreach (glob(\dirname(__DIR__, 3).'/src/Entity/*.php') ?: [] as $file) {
            if (1 === preg_match("/subjectType: '([a-z_]+)'/", (string) file_get_contents($file), $match)) {
                $found[] = $match[1];
            }
        }

        return $found;
    }
}
