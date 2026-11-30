<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wie ein Wert zustande gekommen ist.
 *
 * Die Unterscheidung ist die Grundlage jeder Aussage über Verbrauch: Eine gemessene
 * Temperatur, eine daraus abgeleitete Heizdauer, eine aus einer
 * Abrechnung übernommene Summe und eine Hochrechnung auf das Jahresende sind vier
 * verschiedene Dinge. Wer sie gleich darstellt, behauptet mehr, als er weiß.
 */
enum ValueOrigin: string
{
    /** Vom Gerät geliefert, unverändert übernommen. */
    case Measured = 'measured';

    /** Aus gemessenen Werten errechnet. */
    case Derived = 'derived';

    /** Aus einem fremden Dokument übernommen — Abrechnung, Zählerstand. */
    case Imported = 'imported';

    /** Auf einen Zeitraum fortgeschrieben, für den noch keine Werte vorliegen. */
    case Extrapolated = 'extrapolated';

    /** Von Hand eingetragen. */
    case Manual = 'manual';

    public function label(): string
    {
        return 'value_source.origin.'.$this->value;
    }

    /**
     * Ob der Wert eine Aussage über die Vergangenheit ist oder eine über die Zukunft.
     * Eine Hochrechnung wird in der Oberfläche und in jedem Export als solche gekennzeichnet.
     */
    public function isForecast(): bool
    {
        return self::Extrapolated === $this;
    }
}
