<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Die Bausteine werden gerendert, nicht nur abgelegt.
 *
 * Ein Baustein, den niemand vor der ersten fachlichen Seite ausprobiert, hat seinen ersten
 * Auftritt dort, wo er stört. Geprüft wird das, was die Linie ausmacht: Kopf farbig und
 * Körper hell bei der Kachel, zwei verschiedene Sätze beim Leerzustand, sichtbarer und
 * einzeln entfernbarer Filter.
 */
final class ComponentRenderTest extends KernelTestCase
{
    public function testTheTileCarriesItsHeadAndBody(): void
    {
        $html = $this->render('components/tile.html.twig', [
            'title' => 'Wohnzimmer',
            'glyph' => 'temperature-half',
            'href' => '/raum/1',
            'label' => 'Ist',
            'metric' => "21,5\u{00A0}°C",
            'badge' => 'Zuletzt vor 3 Minuten',
        ]);

        self::assertStringContainsString('<a class="tile" href="/raum/1"', $html);
        self::assertStringContainsString('class="tile__head"', $html);
        self::assertStringContainsString('class="tile__body"', $html);
        self::assertStringContainsString('Wohnzimmer', $html);
        self::assertStringContainsString("21,5\u{00A0}°C", $html);

        // Das Zeichen schmückt; es darf nicht vorgelesen werden.
        self::assertStringContainsString('aria-hidden="true"', $html);

        // Und es steht als Zeichen da, nicht als Quelltext.
        self::assertStringContainsString('<svg class="icon"', $html);
        self::assertStringNotContainsString('&lt;svg', $html);
    }

    public function testTheTileWithoutALinkIsNotAnAnchor(): void
    {
        $html = $this->render('components/tile.html.twig', ['title' => 'Wohnzimmer']);

        self::assertStringContainsString('<div class="tile"', $html);
        self::assertStringNotContainsString('<a class="tile"', $html);
    }

    public function testTheEmptyStateSeparatesNothingThereFromNothingFound(): void
    {
        $nothingThere = $this->render('components/empty-state.html.twig', [
            'filtered' => false,
            'title' => 'Noch keine Räume erfasst',
            'text' => 'Sobald Geräte übernommen sind, stehen die Räume hier.',
        ]);

        $nothingFound = $this->render('components/empty-state.html.twig', [
            'filtered' => true,
            'reset' => '/',
        ]);

        self::assertStringContainsString('Noch keine Räume erfasst', $nothingThere);
        self::assertStringNotContainsString('Nichts gefunden', $nothingThere);

        self::assertStringContainsString('Nichts gefunden', $nothingFound);
        self::assertStringContainsString('Suche zurücksetzen', $nothingFound);
    }

    public function testTheSearchBarKeepsItsStateInTheAddress(): void
    {
        $html = $this->render('components/search-filter.html.twig', [
            'route' => 'dashboard',
            'params' => ['state' => 'active'],
            'search' => 'Bad',
            'placeholder' => 'Raum, Gerät',
            'filterKey' => 'state',
            'filters' => [
                ['value' => 'active', 'label' => 'Aktiv', 'active' => true],
                ['value' => 'all', 'label' => 'Alle', 'active' => false],
            ],
            'active' => [['key' => 'state', 'label' => 'Aktiv']],
        ]);

        // Der übrige Zustand überlebt eine neue Suche.
        self::assertStringContainsString('<input type="hidden" name="state" value="active">', $html);

        // Der gewählte Filter ist nicht allein an der Farbe zu erkennen.
        self::assertStringContainsString('chip--active', $html);
        self::assertStringContainsString('aria-current="true"', $html);

        // Ein wirkender Filter ist sichtbar und einzeln entfernbar.
        self::assertStringContainsString('chip--removable', $html);
        self::assertStringContainsString('entfernen', $html);

        // Über einem gefüllten Feld steht der Löschknopf.
        self::assertStringContainsString('searchbox__clear', $html);
    }

    public function testTheSubnavMarksTheCurrentPageWithMoreThanAColour(): void
    {
        $html = $this->render('components/subnav.html.twig', [
            'label' => 'Seiten dieser Abrechnungsperiode',
            'entries' => [
                ['href' => '/abrechnung/1', 'label' => 'Zeitraum und Saldo', 'current' => true],
                ['href' => '/abrechnung/1/kosten', 'label' => 'Erfasste Kosten', 'current' => false],
            ],
        ]);

        // Verweise, keine Reiter: Jede Unterseite hat ihre eigene Adresse.
        self::assertStringContainsString('href="/abrechnung/1/kosten"', $html);
        self::assertStringContainsString('subnav__link--active', $html);
        self::assertStringContainsString('aria-current="page"', $html);
        self::assertStringContainsString('aria-label="Seiten dieser Abrechnungsperiode"', $html);

        // Nur die aufgerufene Seite trägt die Marke.
        self::assertSame(1, substr_count($html, 'aria-current'));
    }

    public function testTheTabRowMarksOnlyItsOwnLeaf(): void
    {
        $tabs = [
            ['anchor' => 'lage', 'label' => 'Auf einen Blick'],
            ['anchor' => 'befunde', 'label' => 'Befunde'],
        ];

        $html = $this->render('components/tabs.html.twig', [
            'label' => 'Bereiche',
            'tabs' => $tabs,
            'current' => 'befunde',
        ]);

        // Ein Reiter ist ein Verweis auf eine Sprungmarke: Die Adresse bleibt weitergebbar,
        // und ohne CSS steht die Seite vollständig da.
        self::assertStringContainsString('href="#lage"', $html);
        self::assertStringContainsString('href="#befunde"', $html);

        // Der offene Reiter ist nicht allein an der Farbe zu erkennen.
        self::assertStringContainsString('tabs__tab--active', $html);
        self::assertSame(1, substr_count($html, 'aria-current'));

        // Kein `role="tab"`: Das verspräche eine Bedienung mit den Pfeiltasten, die ohne
        // Skript nicht kommt.
        self::assertStringNotContainsString('role="tab"', $html);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context): string
    {
        self::bootKernel();

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render($template, $context);
    }
}
