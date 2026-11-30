<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocumentValue;
use App\Enum\BillingField;
use App\ValueObject\DeviceBlock;

/**
 * Zerlegt die geprüften Angaben einer Abrechnung in ihre Erfassungsgeräte.
 *
 * Die Gerätenummer beginnt ein Gerät. Alles, was danach bis zur nächsten Gerätenummer
 * folgt, gehört dazu. Das ist die Struktur, die ein Textauszug hergibt — die Reihenfolge, in
 * der die Angaben im Dokument standen, steht als laufende Nummer an jedem Wert.
 *
 * Was vor der ersten Gerätenummer steht, gehört keinem Gerät. Abrechnungszeitraum und
 * Gesamtkosten stehen oben auf der Seite; sie einem Gerät zuzuschlagen, nur weil sie vorher
 * kamen, erfände eine Zugehörigkeit.
 *
 * Ein Schätzwert ist ein Verbrauch mit Kennzeichen. Wo die Abrechnung statt der
 * abgelesenen Einheiten eine Schätzung ausweist, ist das der Verbrauch dieses Geräts — und
 * er trägt von hier an das Kennzeichen mit, in jeder Liste und in jedem Diagramm.
 *
 * Verworfene Angaben zählen nicht. Wer eine Zeile beim Prüfen verworfen hat, wollte sie
 * los sein; sie über die Blockbildung wieder hereinzuholen machte die Prüfung wirkungslos.
 *
 * Die Klasse kennt keine Datenbank. Sie bekommt Angaben und gibt Blöcke zurück.
 */
final readonly class DeviceBlocks
{
    /**
     * Die Geräteblöcke in der Reihenfolge, in der sie im Dokument standen.
     *
     * @param iterable<BillingDocumentValue> $values
     *
     * @return list<DeviceBlock>
     */
    public function of(iterable $values): array
    {
        $blocks = [];
        $number = null;
        /** @var array<string, BillingDocumentValue> $fields */
        $fields = [];

        foreach ($this->inDocumentOrder($values) as $value) {
            if (BillingField::DeviceNumber === $value->getField()) {
                $this->append($blocks, $number, $fields);
                $number = $value;
                $fields = [];

                continue;
            }

            if (!$number instanceof BillingDocumentValue || !$value->getField()->isRepeated()) {
                continue;
            }

            // Die erste Angabe je Feld gilt. Eine zweite Verbrauchsangabe innerhalb
            // desselben Geräts gehört woanders hin — geraten wird nicht, welche der beiden
            // gemeint war.
            $fields[$value->getField()->value] ??= $value;
        }

        $this->append($blocks, $number, $fields);

        return $blocks;
    }

    /**
     * Nimmt einen fertigen Block auf — sofern er eine Gerätenummer trägt.
     *
     * Eine leere Nummer ergäbe ein Gerät, das sich in keiner Abrechnung wiederfinden lässt.
     *
     * @param list<DeviceBlock>                   $blocks
     * @param array<string, BillingDocumentValue> $fields
     *
     * @param-out list<DeviceBlock> $blocks
     */
    private function append(array &$blocks, ?BillingDocumentValue $number, array $fields): void
    {
        $value = $number?->effectiveValue();

        if (!$number instanceof BillingDocumentValue || null === $value || '' === trim($value)) {
            return;
        }

        $estimate = $fields[BillingField::EstimatedValue->value] ?? null;
        $consumption = $fields[BillingField::ConsumptionUnits->value] ?? $estimate;

        $blocks[] = new DeviceBlock(
            trim($value),
            $number,
            ($fields[BillingField::RoomName->value] ?? null)?->effectiveValue(),
            ($fields[BillingField::RadiatorOutput->value] ?? null)?->effectiveValue(),
            $consumption?->effectiveValue(),
            $consumption,
            $estimate instanceof BillingDocumentValue,
            isset($fields[BillingField::LnMarking->value]),
        );
    }

    /**
     * Die zählenden Angaben in Dokumentreihenfolge.
     *
     * @param iterable<BillingDocumentValue> $values
     *
     * @return list<BillingDocumentValue>
     */
    private function inDocumentOrder(iterable $values): array
    {
        $ordered = [];

        foreach ($values as $value) {
            if ($value->counts()) {
                $ordered[] = $value;
            }
        }

        usort($ordered, static fn (BillingDocumentValue $left, BillingDocumentValue $right): int => $left->getSequence() <=> $right->getSequence());

        return $ordered;
    }
}
