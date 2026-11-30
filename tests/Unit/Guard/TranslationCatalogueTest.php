<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Die Übersetzungskataloge über den tatsächlichen Bestand.
 *
 * Eine fehlende Übersetzung meldet sich nicht. Symfony gibt den Schlüssel aus — auf der
 * Seite steht dann `billing.cost.title` statt „Recorded costs". Das fällt erst auf, wenn
 * jemand die Seite in der betroffenen Sprache öffnet, und dann in jeder Vorlage
 * gleichzeitig.
 *
 * Ohne Datenbank und ohne Kern: gelesen werden Dateien, verglichen werden Schlüssel.
 */
final class TranslationCatalogueTest extends TestCase
{
    /** Der gepflegte Katalog. Jeder neue Schlüssel entsteht hier. */
    private const string REFERENCE = 'de';

    /** @var list<string> */
    private const array DOMAINS = ['messages', 'validators', 'security'];

    #[DataProvider('domains')]
    public function testTheEnglishCatalogueCarriesEveryGermanKey(string $domain): void
    {
        $guard = new TranslationGuard();

        $german = $guard->keysOf(self::catalogue($domain, self::REFERENCE));
        $english = $guard->keysOf(self::catalogue($domain, 'en'));

        $missing = $guard->missingIn($german, $english);

        self::assertSame([], $missing, \sprintf(
            "Im englischen Katalog \"%s\" fehlen %d Schlüssel:\n  %s",
            $domain,
            \count($missing),
            implode("\n  ", \array_slice($missing, 0, 40)),
        ));
    }

    #[DataProvider('domains')]
    public function testTheEnglishCatalogueCarriesNothingLeftOver(string $domain): void
    {
        $guard = new TranslationGuard();

        $german = $guard->keysOf(self::catalogue($domain, self::REFERENCE));
        $english = $guard->keysOf(self::catalogue($domain, 'en'));

        // Ein Schlüssel, den es auf Deutsch nicht mehr gibt, ist ein Überbleibsel: Er
        // wird nie ausgegeben und täuscht Vollständigkeit vor.
        $leftOver = $guard->missingIn($english, $german);

        self::assertSame([], $leftOver, \sprintf(
            "Der englische Katalog \"%s\" führt %d Schlüssel, die es auf Deutsch nicht gibt:\n  %s",
            $domain,
            \count($leftOver),
            implode("\n  ", \array_slice($leftOver, 0, 40)),
        ));
    }

    #[DataProvider('templates')]
    public function testEveryKeyATemplateUsesExists(string $path): void
    {
        $guard = new TranslationGuard();
        $used = $guard->keysUsedIn(self::read($path));

        $known = [];

        foreach (self::DOMAINS as $domain) {
            $known = [...$known, ...$guard->keysOf(self::catalogue($domain, self::REFERENCE))];
        }

        $unknown = $guard->missingIn($used, $known);

        self::assertSame([], $unknown, \sprintf(
            "%s benutzt Schlüssel, die in keinem Katalog stehen:\n  %s",
            $path,
            implode("\n  ", $unknown),
        ));
    }

    /**
     * Der Prüfer muss anschlagen, sonst prüft er nichts.
     */
    public function testARemovedKeyIsReported(): void
    {
        $guard = new TranslationGuard();

        $german = ['billing.cost.title', 'billing.cost.none'];
        $english = ['billing.cost.title'];

        self::assertSame(['billing.cost.none'], $guard->missingIn($german, $english));
    }

    public function testAKeyWithDotsInItsOwnNameStaysWhole(): void
    {
        $guard = new TranslationGuard();

        // `setting.polling.interval:` steht in einer Zeile und trägt selbst Punkte.
        // Symfony löst das genauso auf wie eine Verschachtelung.
        $keys = $guard->keysOf(['setting' => ['polling.interval' => ['label' => 'Takt']]]);

        self::assertSame(['setting.polling.interval.label'], $keys);
    }

    public function testOnlyLiteralKeysAreCollected(): void
    {
        $guard = new TranslationGuard();

        $template = <<<'TWIG'
            <p>{{ 'billing.cost.title'|trans }}</p>
            <p>{{ ('setting.group.' ~ group)|trans }}</p>
            <p>{{ topic.title|trans }}</p>
            <p>{{ 'anomaly.open_count'|trans({'%count%': 3}) }}</p>
            TWIG;

        // Ein zusammengesetzter Schlüssel steht erst zur Laufzeit fest; ihn hier zu raten
        // hieße, die halbe Vorlagensprache nachzubauen.
        self::assertSame(['billing.cost.title', 'anomaly.open_count'], $guard->keysUsedIn($template));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        foreach (self::DOMAINS as $domain) {
            yield $domain => [$domain];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templates(): iterable
    {
        $root = self::projectDir().'/templates';

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(self::projectDir()) + 1));

            yield $relative => [$relative];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function catalogue(string $domain, string $locale): array
    {
        $path = \sprintf('%s/translations/%s.%s.yaml', self::projectDir(), $domain, $locale);

        if (!is_file($path)) {
            self::fail(\sprintf('Der Katalog "%s.%s.yaml" fehlt.', $domain, $locale));
        }

        $parsed = Yaml::parseFile($path);

        return \is_array($parsed) ? $parsed : [];
    }

    private static function read(string $path): string
    {
        $content = file_get_contents(self::projectDir().'/'.$path);

        if (false === $content) {
            self::fail(\sprintf('Die Datei "%s" ist nicht lesbar.', $path));
        }

        return $content;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 3);
    }
}
