<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was ein Erfassungsgerät zählt.
 *
 * Die Art bestimmt die Einheit, und die Einheit bestimmt, was summiert werden darf. Ein
 * Heizkostenverteiler zählt dimensionslos, ein Wasserzähler in Kubikmetern, ein
 * Wärmemengenzähler in Kilowattstunden. Zwei davon zusammenzuzählen ergäbe eine Zahl ohne
 * Bedeutung — die Summenbildung fragt deshalb zuerst nach der Art.
 *
 * Umgerechnet wird zwischen ihnen nie. Verbrauchseinheiten eines Heizkostenverteilers in
 * Kilowattstunden zu übersetzen verlangte Faktoren, die die Anwendung nicht kennt; das
 * Ergebnis sähe aus wie eine Messung und wäre geraten.
 */
enum MeterKind: string
{
    /** Heizkostenverteiler — zählt dimensionslos. */
    case HeatCostAllocator = 'heat_cost_allocator';

    /** Warmwasserzähler — Kubikmeter. */
    case HotWaterMeter = 'hot_water_meter';

    /** Kaltwasserzähler — Kubikmeter. */
    case ColdWaterMeter = 'cold_water_meter';

    /** Wärmemengenzähler — Kilowattstunden. */
    case HeatMeter = 'heat_meter';

    public function label(): string
    {
        return 'meter.kind.'.$this->value;
    }

    /**
     * Die Einheit, in der dieses Gerät zählt — oder nichts, wo es keine gibt.
     *
     * Ein Heizkostenverteiler liefert bewusst keine: Sein Zählwert ist eine gewichtete
     * Verhältniszahl und keine physikalische Menge. Ihm eine Einheit anzuhängen hieße, eine
     * Genauigkeit zu behaupten, die er nicht hat.
     */
    public function unit(): ?string
    {
        return match ($this) {
            self::HeatCostAllocator => null,
            self::HotWaterMeter, self::ColdWaterMeter => 'm³',
            self::HeatMeter => 'kWh',
        };
    }

    /**
     * Ob dieses Gerät Wasser zählt. Wasser wird getrennt abgerechnet und getrennt
     * ausgewiesen; es mit der Heizung in einer Summe zu führen verwischte beides.
     */
    public function isWater(): bool
    {
        return self::HotWaterMeter === $this || self::ColdWaterMeter === $this;
    }
}
