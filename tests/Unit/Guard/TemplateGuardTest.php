<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Der Wächter selbst wird geprüft, bevor er etwas bewacht.
 *
 * Ein Prüfschritt, der nie rot wird, ist keine Prüfung, sondern eine Beruhigung. Deshalb
 * bekommt er hier beides vorgelegt: den Verstoß, den er finden muss, und die saubere
 * Vorlage, bei der er schweigen muss.
 *
 * Ohne Angabe der abgedeckten Klasse: Der Wächter ist Prüfwerkzeug und liegt deshalb unter
 * `tests/`. Die Abdeckungsmessung sieht nur `src/` an und würde die Angabe als ungültiges
 * Ziel melden.
 */
final class TemplateGuardTest extends TestCase
{
    public function testFindsAHexColorInATemplate(): void
    {
        $findings = $this->guard()->findHardcodedColors('<p class="lead">Text</p>'."\n".'<b style="color: #2f4858">x</b>');

        self::assertNotEmpty($findings);
        self::assertStringContainsString('Zeile 2', $findings[0]);
        self::assertStringContainsString('#2f4858', implode(' ', $findings));
    }

    public function testFindsAColorFunctionAndAnInlineStyle(): void
    {
        $findings = $this->guard()->findHardcodedColors('<div style="background: rgba(0, 0, 0, 0.5)"></div>');

        self::assertStringContainsString('Farbfunktion', implode(' ', $findings));
        self::assertStringContainsString('Stil am Element', implode(' ', $findings));
    }

    public function testTakesAnHtmlEntityForWhatItIs(): void
    {
        // `&#128269;` sieht wie eine Hex-Zahl aus und ist eine Lupe.
        self::assertSame([], $this->guard()->findHardcodedColors('<span>&#128269;</span>'));
    }

    public function testStaysSilentOnATemplateWithoutColors(): void
    {
        self::assertSame([], $this->guard()->findHardcodedColors($this->cleanTemplate()));
    }

    public function testFindsGermanTextBetweenElements(): void
    {
        $findings = $this->guard()->findUntranslatedText('<p>Noch keine Räume erfasst</p>');

        self::assertNotEmpty($findings);
        self::assertStringContainsString('Text ohne Übersetzung', $findings[0]);
    }

    public function testFindsAGermanStringInAnExpression(): void
    {
        $findings = $this->guard()->findUntranslatedText("{{ 'Noch keine Räume' }}");

        self::assertNotEmpty($findings);
        self::assertStringContainsString('Zeichenkette ohne Übersetzung', $findings[0]);
    }

    public function testFindsAGermanAttribute(): void
    {
        $findings = $this->guard()->findUntranslatedText('<input placeholder="Name, Raum">');

        self::assertNotEmpty($findings);
        self::assertStringContainsString('Attribut ohne Übersetzung', $findings[0]);
    }

    public function testFindsASingleCapitalisedGermanWord(): void
    {
        // Ein Anzeigetext muss nicht mehrere Wörter haben, um einer zu sein.
        $findings = $this->guard()->findUntranslatedText("{{ 'Speichern' }}");

        self::assertNotEmpty($findings);
    }

    public function testLetsAClassNameFragmentPass(): void
    {
        // Ein Klassenname gehört in die Vorlage. Der Wächter darf ihn nicht für Text halten,
        // sonst wird er abgeschaltet — und dann prüft er gar nichts mehr.
        $template = "<a class=\"chip{{ active ? ' chip--active' : '' }}\">{{ label }}</a>";

        self::assertSame([], $this->guard()->findUntranslatedText($template));
    }

    public function testLetsATemplatePathPass(): void
    {
        $template = "{{ include('layout/page-header.html.twig', { title: 'dashboard.title'|trans }) }}";

        self::assertSame([], $this->guard()->findUntranslatedText($template));
    }

    public function testAcceptsATranslatedAttribute(): void
    {
        self::assertSame([], $this->guard()->findUntranslatedText('<input placeholder="{{ \'room.search\'|trans }}">'));
    }

    public function testAcceptsThePlaceholderOfATranslation(): void
    {
        // Der Platzhalter benennt eine Lücke im Katalogeintrag. Er ist kein Anzeigetext —
        // angezeigt wird, was an seiner Stelle eingesetzt wird.
        $template = "{{ 'connection.last_success'|trans({'%moment%': moment}) }}";

        self::assertSame([], $this->guard()->findUntranslatedText($template));
    }

    public function testIgnoresCommentsAndEntities(): void
    {
        $template = '{# Dieser Kommentar ist deutsch und darf es sein. #}'."\n".'<span>&times;</span>';

        self::assertSame([], $this->guard()->findUntranslatedText($template));
    }

    public function testStaysSilentOnACleanTemplate(): void
    {
        self::assertSame([], $this->guard()->findUntranslatedText($this->cleanTemplate()));
    }

    private function cleanTemplate(): string
    {
        return <<<'TWIG'
            {# Ein Kommentar auf Deutsch, der nichts anzeigt. #}
            {% set entries = [{ route: 'dashboard', glyph: '🏠', label: 'nav.overview'|trans }] %}
            <nav class="sidebar__nav" aria-label="{{ 'nav.label'|trans }}">
                {% for entry in entries %}
                    <a class="sidebar__link" href="{{ path(entry.route) }}">
                        <span aria-hidden="true">{{ entry.glyph }}</span>
                        <span>{{ entry.label }}</span>
                    </a>
                {% endfor %}
            </nav>
            <a href="#content">{{ 'layout.skip_to_content'|trans }}</a>
            TWIG;
    }

    private function guard(): TemplateGuard
    {
        return new TemplateGuard();
    }
}
