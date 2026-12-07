<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CostCategory;
use App\Entity\Property;
use App\Enum\CostKind;
use App\ValueObject\CostCategorySuggestion;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die mitgelieferten Vorschläge für Kostenarten.
 *
 * Sie werden nicht bei der Einrichtung angelegt. Wer sie haben will, legt sie an; wer
 * eine Abrechnung mit anderen Positionen hat, fängt mit einer leeren Liste an. Sechs
 * ungefragt angelegte Kostenarten stünden bei jedem herum, der sie nie wollte.
 *
 * Der Verteilerschlüssel ist ein Vorschlag im Wortlaut der gewählten Sprache, kein Rechenweg. Was tatsächlich
 * auf der Abrechnung steht, trägt der Benutzer ein.
 */
final readonly class CostCategorySuggestions
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<CostCategorySuggestion>
     */
    public function all(): array
    {
        return [
            new CostCategorySuggestion('district_heating_base', CostKind::Base, 'billing.cost_category_key.by_area'),
            new CostCategorySuggestion('district_heating_use', CostKind::Consumption, 'billing.cost_category_key.mixed'),
            new CostCategorySuggestion('heating_service', CostKind::Base, 'billing.cost_category_key.by_area'),
            new CostCategorySuggestion('meter_rent', CostKind::Base, 'billing.cost_category_key.by_devices'),
            new CostCategorySuggestion('water_cold', CostKind::Consumption, 'billing.cost_category_key.by_use'),
            new CostCategorySuggestion('water_warm', CostKind::Consumption, 'billing.cost_category_key.mixed'),
        ];
    }

    public function find(string $key): ?CostCategorySuggestion
    {
        foreach ($this->all() as $suggestion) {
            if ($suggestion->key === $key) {
                return $suggestion;
            }
        }

        return null;
    }

    /**
     * Macht aus einem Vorschlag eine Kostenart. Der Name kommt aus der Übersetzung und ist
     * von da an ein gewöhnlicher Name — wer ihn ändert, ändert ihn.
     */
    public function toCostCategory(CostCategorySuggestion $suggestion, Property $property): CostCategory
    {
        $type = new CostCategory($property, $this->translator->trans($suggestion->label()), $suggestion->kind);
        $type->setDistributionKey(null === $suggestion->distributionKey ? null : $this->translator->trans($suggestion->distributionKey));

        return $type;
    }
}
