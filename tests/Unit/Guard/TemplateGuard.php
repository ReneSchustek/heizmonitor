<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

/**
 * Durchsucht eine Twig-Vorlage nach zwei Dingen, die dort nicht hingehören: fest
 * verdrahtete Farben und Anzeigetexte ohne Übersetzungsaufruf.
 *
 * Beides ist ein Fehler, der sich nicht von selbst meldet. Eine Farbe in einer Ansicht
 * fällt erst im dunklen Erscheinungsbild auf, ein deutscher Text erst bei der englischen
 * Fassung — dann aber in jeder Vorlage gleichzeitig.
 *
 * Das Verfahren arbeitet nicht mit Löschen, sondern mit Überschreiben durch Leerzeichen:
 * Was geprüft wurde, verschwindet aus dem Text, aber jede Stelle behält ihre Position.
 * Nur so kann der Befund eine Zeilennummer nennen, mit der jemand etwas anfangen kann.
 */
final class TemplateGuard
{
    /**
     * Attribute, deren Wert ein Mensch liest. Ein `class` oder ein `href` gehört nicht dazu.
     */
    private const array HUMAN_ATTRIBUTES = ['placeholder', 'title', 'alt', 'aria-label', 'aria-description'];

    /**
     * @return list<string> je Fundstelle eine Zeile „Zeile N: Grund — Ausschnitt"
     */
    public function findHardcodedColors(string $template): array
    {
        $findings = [];

        // Ein Farbwert als Hex-Zahl: drei, sechs oder acht Stellen. Vorangehendes `&`
        // schließt HTML-Zeichen wie `&#128269;` aus, die zufällig so aussehen.
        $findings = [...$findings, ...$this->collect(
            $template,
            '/(?<![&\w])#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3}(?:[0-9a-fA-F]{2})?)?\b/',
            'Farbwert',
        )];

        $findings = [...$findings, ...$this->collect(
            $template,
            '/\b(?:rgba?|hsla?)\s*\(/i',
            'Farbfunktion',
        )];

        // Ein Stil am Element ist die Stelle, an der eine Farbe sonst landet.
        $findings = [...$findings, ...$this->collect(
            $template,
            '/\sstyle\s*=\s*["\']/i',
            'Stil am Element',
        )];

        return $findings;
    }

    /**
     * @return list<string> je Fundstelle eine Zeile „Zeile N: Grund — Ausschnitt"
     */
    public function findUntranslatedText(string $template): array
    {
        $findings = [];

        $work = $this->blank($template, '/\{#.*?#\}/s');

        $findings = [...$findings, ...$this->findUntranslatedLiterals($work)];

        // Ausdrücke und Anweisungen sind geprüft; ab hier stören sie nur noch.
        $work = $this->blank($work, '/\{\{.*?\}\}/s');
        $work = $this->blank($work, '/\{%.*?%\}/s');

        $findings = [...$findings, ...$this->findUntranslatedAttributes($work)];

        // Übrig bleiben die Textknoten zwischen den Elementen.
        //
        // Das Muster überliest Anführungszeichen ausdrücklich: Ein `>` darf im Wert eines
        // Attributs stehen — `data-action="dragover->sortable#over"` ist genau das. Ein
        // Muster, das am ersten `>` endet, hielte den Rest des Elements für Text und meldete
        // jeden Namen darin als fehlende Übersetzung.
        // Der Elementname darf dabei fehlen: `<{{ tag }} class="tile">` steht nach dem
        // Ausblenden des Ausdrucks als `<     class="tile">` da und ist trotzdem ein Element.
        $work = $this->blank($work, '/<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s');
        $work = $this->blank($work, '/&(?:[a-zA-Z]+|#\d+);/');

        return [...$findings, ...$this->collect($work, '/[A-Za-zÄÖÜäöüß]{2,}/', 'Text ohne Übersetzung')];
    }

    /**
     * Zeichenketten in Ausdrücken und Anweisungen.
     *
     * Was wie ein Anzeigetext aussieht und nicht durch `trans` läuft, ist ein Anzeigetext
     * an der falschen Stelle. Was wie ein Bezeichner aussieht — Schlüssel, Klassenname,
     * Vorlagenpfad —, gehört dorthin und wird durchgelassen.
     *
     * @return list<string>
     */
    private function findUntranslatedLiterals(string $template): array
    {
        $findings = [];

        preg_match_all('/\{[{%](.*?)[%}]\}/s', $template, $matches, \PREG_OFFSET_CAPTURE);

        foreach ($matches[1] as [$expression, $start]) {
            preg_match_all(
                '/([\'"])(.*?)\1(\s*\|\s*trans\b)?/s',
                $expression,
                $literals,
                \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE,
            );

            foreach ($literals as $literal) {
                $value = $literal[2][0];
                // Eine nicht beteiligte Gruppe fehlt entweder ganz oder trägt den Versatz -1.
                $translated = isset($literal[3]) && -1 !== $literal[3][1];

                if ($translated || !$this->readsLikeProse($value)) {
                    continue;
                }

                $findings[] = $this->describe($template, $start + $literal[0][1], 'Zeichenkette ohne Übersetzung', $value);
            }
        }

        return $findings;
    }

    /**
     * @return list<string>
     */
    private function findUntranslatedAttributes(string $template): array
    {
        $findings = [];
        $names = implode('|', self::HUMAN_ATTRIBUTES);

        preg_match_all(
            '/\b('.$names.')\s*=\s*"([^"]*)"/i',
            $template,
            $matches,
            \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE,
        );

        foreach ($matches as $match) {
            $value = $match[2][0];

            if ('' === trim($value) || !preg_match('/[A-Za-zÄÖÜäöüß]{2,}/', $value)) {
                continue;
            }

            $findings[] = $this->describe($template, $match[0][1], 'Attribut ohne Übersetzung', $match[0][0]);
        }

        return $findings;
    }

    /**
     * Unterscheidet Anzeigetext von Bezeichner.
     *
     * Drei Merkmale verraten den Text: ein Umlaut, ein Leerzeichen zwischen zwei Wörtern
     * oder ein Zeichen, das in einem Bezeichner nichts zu suchen hat — allen voran ein
     * Großbuchstabe. Ein Klassenname wie `chip--active` trägt keines davon; er darf und
     * muss in der Vorlage stehen.
     */
    private function readsLikeProse(string $value): bool
    {
        $value = trim($value);

        if (!preg_match('/[A-Za-zÄÖÜäöüß]{2,}/', $value)) {
            return false;
        }

        // Ein Bezeichner in Großbuchstaben mit Unterstrich — `ROLE_ADMIN`,
        // `IS_AUTHENTICATED_FULLY`, `PUBLIC_ACCESS`. Er gehört in die Vorlage und wird
        // nicht übersetzt. Der Unterstrich ist die Bedingung: Ein einzelnes großes Wort
        // wie „ACHTUNG" bleibt damit ein Anzeigetext.
        if (preg_match('/^[A-Z][A-Z0-9]*(_[A-Z0-9]+)+$/', $value)) {
            return false;
        }

        // Ein Platzhalter einer Übersetzung — `%moment%`, `%count%`. Er ist der Name einer
        // Lücke im Katalogeintrag und nicht der Text, der darin steht.
        if (preg_match('/^%[a-z_]+%$/', $value)) {
            return false;
        }

        if (preg_match('/[ÄÖÜäöüß]/', $value)) {
            return true;
        }

        if (preg_match('/[A-Za-z] [A-Za-z]/', $value)) {
            return true;
        }

        return !preg_match('#^[a-z0-9_./-]+$#', $value);
    }

    /**
     * @return list<string>
     */
    private function collect(string $template, string $pattern, string $reason): array
    {
        preg_match_all($pattern, $template, $matches, \PREG_OFFSET_CAPTURE);

        $findings = [];

        foreach ($matches[0] as [$hit, $offset]) {
            $findings[] = $this->describe($template, $offset, $reason, $hit);
        }

        return $findings;
    }

    private function describe(string $template, int $offset, string $reason, string $excerpt): string
    {
        $line = substr_count(substr($template, 0, $offset), "\n") + 1;

        return \sprintf('Zeile %d: %s — %s', $line, $reason, trim($excerpt));
    }

    /**
     * Überschreibt jeden Treffer mit Leerzeichen und lässt Zeilenumbrüche stehen, damit
     * die Zeilennummern der übrigen Fundstellen stimmen.
     */
    private function blank(string $template, string $pattern): string
    {
        $replaced = preg_replace_callback(
            $pattern,
            static fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]) ?? '',
            $template,
        );

        return $replaced ?? $template;
    }
}
