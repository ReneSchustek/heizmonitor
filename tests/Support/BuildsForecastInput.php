<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\ValueObject\ConsumptionCell;
use App\ValueObject\ForecastInput;
use App\ValueObject\Quantity;

/**
 * Eingaben für die Hochrechnungsverfahren, ohne Datenbank.
 *
 * Die Zahlen sind so gewählt, dass sie sich im Kopf nachrechnen lassen: eine Periode von
 * hundert Tagen, ein Stichtag nach fünfzig, ein Vorjahr von 730 Einheiten in 365 Tagen. Wer
 * eine Prognose in einem Papier verwendet, muss sie nachrechnen können — und wer das
 * Verfahren ändert, soll an der Prüfung sehen, was er verändert hat.
 */
trait BuildsForecastInput
{
    /** Die laufende Periode: hundert Tage, damit jeder Anteil eine glatte Zahl ist. */
    private const string PERIOD_FROM = '2025-01-01';

    private const string PERIOD_UNTIL = '2025-04-10';

    /** Der Stichtag genau in der Mitte. */
    private const string HALF_WAY = '2025-02-19';

    /**
     * @param list<ConsumptionCell> $history
     */
    private function input(
        ?string $soFar = null,
        ?string $recordedOn = null,
        array $history = [],
        ?float $degreeDayShare = null,
        ?float $weatherRatio = null,
    ): ForecastInput {
        return new ForecastInput(
            $this->currentPeriod(),
            null,
            null === $soFar ? null : Quantity::of($soFar),
            null === $recordedOn ? null : new \DateTimeImmutable($recordedOn),
            $history,
            $degreeDayShare,
            $weatherRatio,
        );
    }

    /**
     * Eine abgeschlossene Periode mit ihrem Verbrauch — der Stützpunkt der Verfahren, die
     * zurückschauen.
     */
    private function closedYear(string $total, string $from = '2023-01-01', string $until = '2023-12-31'): ConsumptionCell
    {
        $period = new BillingPeriod($this->testUnit(), 'Abrechnung '.$from, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $quantity = Quantity::of($total);

        return new ConsumptionCell($period, $quantity, $quantity, [], false, false);
    }

    /**
     * Eine Periode ohne Messung — sie darf in keinem Verfahren als Stützpunkt zählen.
     */
    private function unmeasuredYear(string $from = '2022-01-01', string $until = '2022-12-31'): ConsumptionCell
    {
        return ConsumptionCell::unmeasured(
            new BillingPeriod($this->testUnit(), 'Abrechnung '.$from, new \DateTimeImmutable($from), new \DateTimeImmutable($until)),
        );
    }

    private function currentPeriod(): BillingPeriod
    {
        return new BillingPeriod(
            $this->testUnit(),
            'Abrechnung 2025',
            new \DateTimeImmutable(self::PERIOD_FROM),
            new \DateTimeImmutable(self::PERIOD_UNTIL),
        );
    }

    private function testUnit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit(new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')), 'Wohnung');
    }
}
