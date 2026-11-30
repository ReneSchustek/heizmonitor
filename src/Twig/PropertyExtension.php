<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Property;
use App\Service\PropertyContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Das gewählte Objekt für die Seitenleiste.
 *
 * Die Seitenleiste steht auf jeder Seite und kann die Auskunft nicht von jedem Controller
 * gereicht bekommen: Eine Angabe, die jeder mitreichen müsste, wird irgendwo vergessen.
 */
final class PropertyExtension extends AbstractExtension
{
    public function __construct(
        private readonly PropertyContext $context,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('current_property', $this->context->current(...)),
            new TwigFunction('property_choices', $this->choices(...)),
        ];
    }

    /**
     * Die Objekte zur Auswahl — leer, solange es nichts zu wählen gibt. Der Einzelfall
     * bekommt damit keine Auswahl zu sehen, ohne dass die Vorlage zählen muss.
     *
     * @return list<Property>
     */
    public function choices(): array
    {
        return $this->context->needsChoice() ? $this->context->available() : [];
    }
}
