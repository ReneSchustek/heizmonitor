<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\MeterReading;
use App\Entity\Unit;
use App\Enum\MeterKind;
use App\Repository\MeterReadingRepository;
use App\ValueObject\Quantity;
use App\ValueObject\WaterOverview;
use App\ValueObject\WaterUsage;

/**
 * Der Wasserverbrauch einer Einheit über die Abrechnungsperioden.
 *
 * Wasser wird getrennt geführt und mit nichts verrechnet. Es hat eine eigene Einheit,
 * einen eigenen Preis und eine eigene Abrechnung; es in die Wärmedarstellung zu mischen
 * verwischte beides. Diese Klasse kennt deshalb keine Heizdaten.
 *
 * Warm und kalt bleiben getrennte Reihen. Beides sind Kubikmeter, und beides kostet
 * Verschiedenes.
 *
 * Eine Abfrage für die ganze Auswertung. Eine je Periode und Wasserart ergäbe bei fünf
 * Abrechnungsjahren zehn.
 */
final readonly class WaterAnalysis
{
    public function __construct(
        private MeterReadingRepository $readings,
    ) {
    }

    public function forUnit(Unit $unit): WaterOverview
    {
        $grouped = $this->groupedByPeriodAndKind($unit);

        return new WaterOverview(
            $unit,
            $this->seriesOf($grouped, MeterKind::HotWaterMeter),
            $this->seriesOf($grouped, MeterKind::ColdWaterMeter),
        );
    }

    /**
     * Die Ablesungen, gebündelt nach Periode und Wasserart.
     *
     * @return array<string, non-empty-list<MeterReading>>
     */
    private function groupedByPeriodAndKind(Unit $unit): array
    {
        $grouped = [];

        foreach ($this->readings->findForUnit($unit) as $reading) {
            $kind = $reading->getDevice()->getKind();

            if ($kind->isWater()) {
                $grouped[\sprintf('%d|%s', (int) $reading->getPeriod()->getId(), $kind->value)][] = $reading;
            }
        }

        return $grouped;
    }

    /**
     * Die Reihe einer Wasserart, in Zeitrichtung.
     *
     * @param array<string, non-empty-list<MeterReading>> $grouped
     *
     * @return list<WaterUsage>
     */
    private function seriesOf(array $grouped, MeterKind $kind): array
    {
        $series = [];

        foreach ($grouped as $key => $readings) {
            if (str_ends_with($key, '|'.$kind->value)) {
                $series[] = $this->usageOf($readings, $kind);
            }
        }

        usort(
            $series,
            static fn (WaterUsage $left, WaterUsage $right): int => $left->period->getStartsOn() <=> $right->period->getStartsOn(),
        );

        return $series;
    }

    /**
     * Die Summe einer Periode — mehrere Zähler derselben Art werden addiert.
     *
     * @param non-empty-list<MeterReading> $readings
     */
    private function usageOf(array $readings, MeterKind $kind): WaterUsage
    {
        $total = Quantity::zero($kind->unit());
        $estimated = false;

        foreach ($readings as $reading) {
            $total = $total->plus($reading->getConsumption());
            $estimated = $estimated || $reading->isEstimated();
        }

        return new WaterUsage($readings[0]->getPeriod(), $kind, $total, $readings, $estimated);
    }
}
