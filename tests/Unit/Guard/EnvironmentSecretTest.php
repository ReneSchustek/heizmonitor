<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Keine versionierte Umgebungsdatei trägt ein echtes Anwendungsgeheimnis.
 *
 * Ein Geheimnis in einer versionierten Datei ist ein veröffentlichtes Geheimnis — spätestens
 * mit dem nächsten Abgleich des Repositorys, und aus der Historie holt es kein Folgecommit
 * zurück. Ein echter Wert gehört in die Datei mit `.local` am Ende oder in die Umgebung.
 *
 * Ohne Angabe der abgedeckten Klasse: Der Wächter ist Prüfwerkzeug und liegt unter `tests/`.
 */
final class EnvironmentSecretTest extends TestCase
{
    public function testNoVersionedEnvironmentFileCarriesASecret(): void
    {
        $files = self::versionedEnvironmentFiles();
        self::assertContains('.env', array_keys($files), 'Es wurde keine Umgebungsdatei gefunden.');

        foreach ($files as $name => $path) {
            self::assertSame(
                [],
                $this->guard()->findSecrets((string) file_get_contents($path)),
                \sprintf('%s trägt ein erzeugtes Geheimnis. Der echte Wert gehört in %s.local.', $name, $name),
            );
        }
    }

    public function testFindsAGeneratedSecret(): void
    {
        $findings = $this->guard()->findSecrets("APP_ENV=dev\nAPP_SECRET=".self::generated(32)."\n");

        self::assertSame(['Zeile 2: APP_SECRET'], $findings);
    }

    public function testFindsALongerSecretInQuotes(): void
    {
        self::assertNotSame([], $this->guard()->findSecrets("APP_SECRET='".self::generated(64)."'"));
    }

    public function testNeverRepeatsTheValue(): void
    {
        $secret = self::generated(32);

        self::assertStringNotContainsString($secret, implode(' ', $this->guard()->findSecrets('APP_SECRET='.$secret)));
    }

    public function testStaysSilentOnAPlaceholder(): void
    {
        self::assertSame([], $this->guard()->findSecrets('APP_SECRET=entwicklung-eigenen-wert-in-env-dev-local-setzen'));
    }

    public function testStaysSilentOnAnEmptyValue(): void
    {
        self::assertSame([], $this->guard()->findSecrets("APP_SECRET=\n"));
    }

    public function testStaysSilentOnAShortTestValue(): void
    {
        // Die Testumgebung braucht einen festen Wert, und der gilt nirgends sonst.
        self::assertSame([], $this->guard()->findSecrets("APP_SECRET='\$ecretf0rt3st'"));
    }

    /**
     * Die Umgebungsdateien im Projektverzeichnis, die ins Repository gehören.
     *
     * Ausgenommen sind genau die, die `.gitignore` herausnimmt: alles mit `.local` — dort
     * gehört ein echter Wert hin — und `.env.docker`, die Kopie der Vorlage mit den Werten
     * des Betriebs.
     *
     * @return array<string, string> Dateiname => Pfad
     */
    private static function versionedEnvironmentFiles(): array
    {
        $directory = \dirname(__DIR__, 3);
        $files = [];

        foreach (scandir($directory) ?: [] as $name) {
            if (!str_starts_with($name, '.env') || str_contains($name, '.local') || '.env.docker' === $name) {
                continue;
            }

            $files[$name] = $directory.'/'.$name;
        }

        return $files;
    }

    /**
     * Eine Hexfolge zur Laufzeit gebaut — als Literal stünde hier selbst ein Wert, den ein
     * Prüfer für ein Geheimnis halten müsste.
     */
    private static function generated(int $length): string
    {
        return substr(str_repeat('0123456789abcdef', intdiv($length, 16) + 1), 0, $length);
    }

    private function guard(): EnvironmentSecretGuard
    {
        return new EnvironmentSecretGuard();
    }
}
