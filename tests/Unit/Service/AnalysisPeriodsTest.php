<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Unit;
use App\Enum\PeriodPreset;
use App\Repository\BillingPeriodRepository;
use App\Repository\PaymentRepository;
use App\Service\AnalysisPeriods;
use App\Service\BillingPeriods;
use App\Service\PaymentSchedule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Zeitraumauswahl.
 *
 * Der Vorzeitraum ist der heikle Teil. Er muss fachlich richtig sein und nicht nur
 * gleich lang: Wer den Februar mit den 28 Tagen vor dem 1. Februar vergleicht, vergleicht
 * ihn mit einem Stück Januar.
 *
 * Gerechnet wird in der Zeitzone des Objekts. Geprüft wird deshalb auch über den
 * Monatswechsel, den Jahreswechsel und die Zeitumstellung.
 */
final class AnalysisPeriodsTest extends TestCase
{
    public function testTodayRunsFromMidnightToMidnight(): void
    {
        $period = $this->at('2026-03-10 14:23:00')->of($this->property(), PeriodPreset::Today);

        self::assertSame('2026-03-10 00:00', $this->local($period->from));
        self::assertSame('2026-03-11 00:00', $this->local($period->until));
        self::assertSame('2026-03-09 00:00', $this->local($period->previous?->from));
    }

    public function testYesterdayIsTheDayBeforeAndComparesWithTheOneBeforeThat(): void
    {
        $period = $this->at('2026-03-10 14:23:00')->of($this->property(), PeriodPreset::Yesterday);

        self::assertSame('2026-03-09 00:00', $this->local($period->from));
        self::assertSame('2026-03-10 00:00', $this->local($period->until));
        self::assertSame('2026-03-08 00:00', $this->local($period->previous?->from));
    }

    public function testTheLastTwentyFourHoursEndNowAndNotAtMidnight(): void
    {
        $period = $this->at('2026-03-10 14:23:00')->of($this->property(), PeriodPreset::Last24Hours);

        self::assertSame('2026-03-09 14:23', $this->local($period->from));
        self::assertSame('2026-03-10 14:23', $this->local($period->until));
        self::assertFalse($period->coversWholeDays());
    }

    public function testSevenDaysIncludeTodayAndCompareWithTheSevenBefore(): void
    {
        $period = $this->at('2026-03-10 14:23:00')->of($this->property(), PeriodPreset::Last7Days);

        self::assertSame('2026-03-04 00:00', $this->local($period->from));
        self::assertSame('2026-03-11 00:00', $this->local($period->until));
        self::assertSame('2026-02-25 00:00', $this->local($period->previous?->from));
        self::assertSame('2026-03-04 00:00', $this->local($period->previous?->until));
        self::assertSame(7, $period->days());
    }

    public function testThirtyDaysReachOverTheMonthBoundary(): void
    {
        $period = $this->at('2026-03-10 08:00:00')->of($this->property(), PeriodPreset::Last30Days);

        self::assertSame('2026-02-09 00:00', $this->local($period->from));
        self::assertSame('2026-03-11 00:00', $this->local($period->until));
        self::assertSame(30, $period->days());
    }

    public function testTheCurrentMonthComparesWithTheSameStretchOfTheMonthBefore(): void
    {
        $period = $this->at('2026-03-10 08:00:00')->of($this->property(), PeriodPreset::CurrentMonth);

        self::assertSame('2026-03-01 00:00', $this->local($period->from));
        self::assertSame('2026-03-11 00:00', $this->local($period->until));

        // Zehn Tage gegen zehn Tage: Der ganze Februar stünde gegen zehn Märztage, und die
        // Zahl darunter hieße „minus siebzig Prozent".
        self::assertSame('2026-02-01 00:00', $this->local($period->previous?->from));
        self::assertSame('2026-02-11 00:00', $this->local($period->previous?->until));
    }

    public function testTheCurrentMonthNeverReachesIntoTheRunningMonth(): void
    {
        // Am 31. Januar ist das Stück länger als der ganze Februar. Der Vorzeitraum endet
        // trotzdem am 1. Februar und nicht mitten im Februar.
        $period = $this->at('2026-01-31 08:00:00')->of($this->property(), PeriodPreset::CurrentMonth);

        self::assertSame('2026-01-01 00:00', $this->local($period->from));
        self::assertSame('2026-01-01 00:00', $this->local($period->previous?->until));
    }

    public function testTheLastMonthIsAWholeMonthAndComparesWithTheMonthBefore(): void
    {
        $period = $this->at('2026-03-10 08:00:00')->of($this->property(), PeriodPreset::LastMonth);

        self::assertSame('2026-02-01 00:00', $this->local($period->from));
        self::assertSame('2026-03-01 00:00', $this->local($period->until));

        // Der Vorzeitraum eines Monats ist der Vormonat — nicht „dieselbe Anzahl Tage
        // davor", was mitten im Januar begänne.
        self::assertSame('2026-01-01 00:00', $this->local($period->previous?->from));
        self::assertSame('2026-02-01 00:00', $this->local($period->previous?->until));
    }

    public function testTheYearComparesWithTheSameStretchOfTheYearBefore(): void
    {
        $period = $this->at('2026-03-10 08:00:00')->of($this->property(), PeriodPreset::CurrentYear);

        self::assertSame('2026-01-01 00:00', $this->local($period->from));
        self::assertSame('2026-03-11 00:00', $this->local($period->until));
        self::assertSame('2025-01-01 00:00', $this->local($period->previous?->from));
        self::assertSame('2025-03-11 00:00', $this->local($period->previous?->until));
    }

    public function testTheYearBoundaryIsCrossedCorrectly(): void
    {
        $period = $this->at('2026-01-01 06:00:00')->of($this->property(), PeriodPreset::Yesterday);

        self::assertSame('2025-12-31 00:00', $this->local($period->from));
        self::assertSame('2026-01-01 00:00', $this->local($period->until));
    }

    public function testADayWithATimeChangeKeepsItsMidnights(): void
    {
        // In der Nacht zum 29. März 2026 wird die Uhr vorgestellt: Der Tag hat 23 Stunden.
        $period = $this->at('2026-03-29 12:00:00')->of($this->property(), PeriodPreset::Today);

        self::assertSame('2026-03-29 00:00', $this->local($period->from));
        self::assertSame('2026-03-30 00:00', $this->local($period->until));
        self::assertSame(23 * 3600, $period->seconds());
    }

    public function testAFreeChoiceComparesWithTheEquallyLongStretchBefore(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');
        $from = new \DateTimeImmutable('2026-03-01 00:00:00', $this->zone());

        $period = $periods->custom($from, $from->modify('+10 days'));

        self::assertSame(PeriodPreset::Custom, $period->preset);
        self::assertSame('2026-02-19 00:00', $this->local($period->previous?->from));
        self::assertSame('2026-03-01 00:00', $this->local($period->previous?->until));
    }

    public function testTheChoiceSurvivesTheAddressBar(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');
        $property = $this->property();

        $chosen = $periods->fromQuery($property, ['zeitraum' => 'vormonat']);

        self::assertSame(PeriodPreset::LastMonth, $chosen->preset);
        self::assertSame(['zeitraum' => 'vormonat'], $chosen->toQuery());
    }

    public function testAFreeChoiceSurvivesTheAddressBarWithBothDays(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');

        $chosen = $periods->fromQuery($this->property(), ['zeitraum' => 'frei', 'von' => '2026-02-01', 'bis' => '2026-02-28']);

        self::assertSame('2026-02-01 00:00', $this->local($chosen->from));
        // Nach außen einschließend: Wer „bis 28.02." wählt, meint den 28. mit.
        self::assertSame('2026-03-01 00:00', $this->local($chosen->until));
        self::assertSame(['zeitraum' => 'frei', 'von' => '2026-02-01', 'bis' => '2026-02-28'], $chosen->toQuery());
    }

    public function testTheLastDayIsTheOneTheChoiceNamed(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');

        $chosen = $periods->fromQuery($this->property(), ['zeitraum' => 'frei', 'von' => '2026-02-01', 'bis' => '2026-02-28']);

        // Das Ende schließt aus, das Datumsfeld schließt ein. Zeigte es das Ende
        // unverändert, schickte jeder Druck auf „Anzeigen" einen Tag mehr zurück, und der
        // Zeitraum wüchse bei jedem Aufruf.
        self::assertSame('2026-02-28 00:00', $this->local($chosen->lastDay()));
    }

    public function testAnUnusableChoiceFallsBackInsteadOfFailing(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');

        // Eine Adresse aus einem alten Lesezeichen soll etwas zeigen.
        self::assertSame(PeriodPreset::Last7Days, $periods->fromQuery($this->property(), ['zeitraum' => 'irgendwas'])->preset);
        self::assertSame(PeriodPreset::Last7Days, $periods->fromQuery($this->property(), [])->preset);
        self::assertSame(PeriodPreset::Last7Days, $periods->fromQuery($this->property(), ['zeitraum' => 'frei', 'von' => 'gestern'])->preset);
        self::assertSame(PeriodPreset::Last7Days, $periods->fromQuery($this->property(), ['zeitraum' => 'frei', 'von' => '2026-03-10', 'bis' => '2026-03-01'])->preset);
    }

    public function testABillingYearIsHiddenWhileNoPeriodExists(): void
    {
        $periods = $this->at('2026-03-10 08:00:00');

        self::assertNotContains(PeriodPreset::BillingYear, PeriodPreset::selectable(false));
        self::assertContains(PeriodPreset::BillingYear, PeriodPreset::selectable(true));
        // Über die Adresszeile erzwungen führt es auf die Vorgabe statt auf eine leere Seite.
        self::assertSame(PeriodPreset::Last7Days, $periods->fromQuery($this->property(), ['zeitraum' => 'abrechnungsjahr'])->preset);
        self::assertFalse($periods->hasBillingYear($this->property()));
    }

    public function testABillingYearIsOfferedOnceAPeriodIsRecorded(): void
    {
        $property = $this->property();
        $unit = new Unit($property, 'Wohnung');
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2025/2026',
            new \DateTimeImmutable('2025-12-01'),
            new \DateTimeImmutable('2026-11-30'),
        );

        $periods = $this->withPeriod('2026-03-10 08:00:00', $period);

        self::assertTrue($periods->hasBillingYear($property));

        $chosen = $periods->fromQuery($property, ['zeitraum' => 'abrechnungsjahr'], true);

        self::assertSame(PeriodPreset::BillingYear, $chosen->preset);
        // Beide Randtage gehören dazu; das Ende ist der erste Augenblick danach.
        self::assertSame('2025-12-01 00:00', $this->local($chosen->from));
        self::assertSame('2026-12-01 00:00', $this->local($chosen->until));
    }

    public function testTheTimezoneOfThePropertyDecidesWhereTheDayBegins(): void
    {
        $lisbon = new Property('Ferienwohnung', 'Europe/Lisbon', 'EUR', new \DateTimeImmutable('2026-01-01'));

        // 00:30 Uhr in Berlin ist 23:30 des Vortags in Lissabon — dort beginnt „heute"
        // eine Stunde später.
        $period = $this->at('2026-03-10 00:30:00')->of($lisbon, PeriodPreset::Today);

        self::assertSame('2026-03-09', $period->from->setTimezone(new \DateTimeZone('Europe/Lisbon'))->format('Y-m-d'));
    }

    public function testWholeDaysAreRecognisedAsSuch(): void
    {
        $periods = $this->at('2026-03-10 14:23:00');

        self::assertTrue($periods->of($this->property(), PeriodPreset::Last7Days)->coversWholeDays());
        self::assertFalse($periods->of($this->property(), PeriodPreset::Last24Hours)->coversWholeDays());
    }

    public function testAPeriodKnowsWhetherAMomentBelongsToIt(): void
    {
        $period = $this->at('2026-03-10 08:00:00')->of($this->property(), PeriodPreset::Today);

        self::assertTrue($period->contains(new \DateTimeImmutable('2026-03-10 23:59:00', $this->zone())));
        // Das Ende ist ausschließend: Kein Messwert gehört zu zwei Zeiträumen.
        self::assertFalse($period->contains(new \DateTimeImmutable('2026-03-11 00:00:00', $this->zone())));
    }

    private function at(string $moment): AnalysisPeriods
    {
        $clock = new MockClock(new \DateTimeImmutable($moment, $this->zone()));

        // Ohne erfasste Abrechnungsperiode: Die beiden Abrechnungsjahre fallen dann auf die
        // Vorgabe zurück, und genau das gehört hier geprüft.
        $periods = $this->createStub(BillingPeriodRepository::class);
        $periods->method('findForProperty')->willReturn([]);

        return new AnalysisPeriods(new BillingPeriods($periods, $clock, new PaymentSchedule($this->createStub(PaymentRepository::class), $clock)), $clock);
    }

    /**
     * Mit einer erfassten Periode — dann steht das Abrechnungsjahr zur Wahl.
     */
    private function withPeriod(string $moment, BillingPeriod $period): AnalysisPeriods
    {
        $clock = new MockClock(new \DateTimeImmutable($moment, $this->zone()));

        $periods = $this->createStub(BillingPeriodRepository::class);
        $periods->method('findForProperty')->willReturn([$period]);
        $periods->method('findBefore')->willReturn(null);

        return new AnalysisPeriods(new BillingPeriods($periods, $clock, new PaymentSchedule($this->createStub(PaymentRepository::class), $clock)), $clock);
    }

    private function local(?\DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone($this->zone())->format('Y-m-d H:i');
    }

    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
