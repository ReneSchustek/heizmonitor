<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\LegalDetails;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Betreiber und Quelltext für die Fußzeile.
 *
 * Die Fußzeile steht auf jeder Seite und kann die Auskunft nicht von jedem Controller
 * gereicht bekommen: Eine Angabe, die jeder mitreichen müsste, wird irgendwo vergessen.
 */
final class LegalExtension extends AbstractExtension
{
    public function __construct(
        private readonly LegalDetails $details,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('legal_operator', $this->details->operator(...)),
            new TwigFunction('source_url', $this->details->sourceUrl(...)),
        ];
    }
}
