<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Die Fassung steht an drei Stellen — und überall gleich.
 *
 * Sie steht mehrfach, weil sie drei verschiedene Leser hat. `app.version` steht in
 * Fußzeile, Impressum und jeder Sicherung; die Änderungsliste sagt, was diese Fassung
 * ausmacht; die Kennzeichnung im Verlauf sagt, welcher Stand ausgeliefert wurde. Keiner der
 * drei kann die anderen lesen.
 *
 * In `composer.json` steht sie nicht. Composer rät davon ab und
 * `composer validate --strict` weist es ab: Die Fassung eines Pakets ist seine
 * Kennzeichnung im Verlauf, nicht ein Feld, das jemand von Hand nachzieht.
 *
 * Die beiden Stellen im Baum prüft dieser Wächter. Zwei Zahlen, die auseinanderlaufen,
 * sind schlimmer als eine: Eine Sicherung stammte dann scheinbar aus einer Fassung, zu der
 * die Änderungsliste nichts sagt.
 */
final class VersionTest extends TestCase
{
    public function testTheChangelogAndTheApplicationNameTheSameVersion(): void
    {
        self::assertSame($this->released(), $this->configured());
    }

    public function testTheVersionIsASemanticOne(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $this->configured());
    }

    /**
     * Die jüngste veröffentlichte Fassung aus der Änderungsliste.
     */
    private function released(): string
    {
        $changelog = file_get_contents($this->root().'/CHANGELOG.md');
        self::assertIsString($changelog);

        if (1 !== preg_match('/^## (\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?) /m', $changelog, $found)) {
            self::fail('Die Änderungsliste nennt keine veröffentlichte Fassung.');
        }

        return $found[1];
    }

    /**
     * Die Fassung aus den Dienstparametern — als Text gelesen, ohne den Behälter zu bauen.
     */
    private function configured(): string
    {
        $services = file_get_contents($this->root().'/config/services.yaml');
        self::assertIsString($services);

        if (1 !== preg_match("/^\s*app\.version:\s*'([^']+)'/m", $services, $found)) {
            self::fail('Die Dienstparameter nennen keine Fassung.');
        }

        return $found[1];
    }

    private function root(): string
    {
        return \dirname(__DIR__, 3);
    }
}
