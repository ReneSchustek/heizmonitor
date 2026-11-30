<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\CostKind;

/**
 * Ein Vorschlag für eine Kostenart — nicht mehr.
 *
 * Er wird erst zur Kostenart, wenn jemand ihn anlegt. Jede Abrechnung führt andere
 * Positionen; eine fest verdrahtete Liste wäre am Tag der ersten fremden Rechnung falsch.
 */
final readonly class CostCategorySuggestion
{
    public function __construct(
        public string $key,
        public CostKind $kind,
        public ?string $distributionKey = null,
    ) {
    }

    public function label(): string
    {
        return 'billing.cost_category_suggestion.'.$this->key.'.name';
    }

    public function description(): string
    {
        return 'billing.cost_category_suggestion.'.$this->key.'.text';
    }
}
