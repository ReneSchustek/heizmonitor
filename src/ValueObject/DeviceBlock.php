<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\BillingDocumentValue;

/**
 * Die Angaben zu einem Erfassungsgerät, so wie sie in einer Abrechnung beieinanderstehen.
 *
 * Eine Abrechnung führt ihre Geräte untereinander. Gerätenummer, Raumname, Leistung und
 * Verbrauchseinheiten stehen in einer Zeile oder in aufeinanderfolgenden Zeilen; die nächste
 * Gerätenummer beginnt das nächste Gerät. Mehr Struktur gibt ein Textauszug nicht her, und
 * mehr anzunehmen hieße, sich eine Tabelle auszudenken, die im Dokument nicht steht.
 *
 * Jede Angabe behält ihre Fundstelle. Der Block trägt nicht die Werte, sondern die
 * geprüften Angaben selbst — damit auch am fertigen Gerät und an der fertigen Ablesung noch
 * steht, auf welcher Seite die Zahl gefunden wurde.
 */
final readonly class DeviceBlock
{
    public function __construct(
        public string $number,
        public BillingDocumentValue $numberSource,
        public ?string $roomName = null,
        public ?string $radiatorOutput = null,
        public ?string $consumption = null,
        public ?BillingDocumentValue $consumptionSource = null,
        public bool $estimated = false,
        public bool $tenantChange = false,
    ) {
    }

    /**
     * Ob der Block genug hergibt, um daraus eine Ablesung zu machen.
     *
     * Ein Gerät ohne Verbrauchsangabe entsteht trotzdem — es ist ein Stammdatum, und der
     * Verbrauch lässt sich nachtragen. Eine Ablesung ohne Zahl dagegen wäre eine leere
     * Behauptung.
     */
    public function hasConsumption(): bool
    {
        return null !== $this->consumption && $this->consumptionSource instanceof BillingDocumentValue;
    }
}
