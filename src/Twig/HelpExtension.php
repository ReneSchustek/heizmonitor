<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\HelpTopic;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Das Thema der Hilfe, auf das eine Seite verweist.
 *
 * Es steht in der Vorlage und nicht im Controller. Welche Hilfe zu einer Seite gehört,
 * ist eine Frage der Darstellung; ein Controller, der sie mitreicht, müsste sie in jeder
 * Aktion mitreichen — und würde sie irgendwo vergessen.
 *
 * Ein unbekanntes Thema bricht die Seite. Ein stillschweigend fehlendes Fragezeichen
 * fiele niemandem auf; ein Fehler beim Aufwärmen der Vorlagen fällt sofort auf.
 */
final class HelpExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('help_topic', $this->topic(...)),
        ];
    }

    public function topic(string $value): HelpTopic
    {
        return HelpTopic::tryFrom($value)
            ?? throw new \InvalidArgumentException(\sprintf('Das Hilfethema "%s" gibt es nicht.', $value));
    }
}
