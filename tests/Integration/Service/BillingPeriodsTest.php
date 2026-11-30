<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Unit;
use App\Repository\BillingPeriodRepository;
use App\Service\BillingPeriods;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Die Abrechnungsperioden einer Einheit.
 *
 * Zwei Perioden über denselben Tag wären ein doppelt gezählter Abschlag. Deshalb wird
 * die Überschneidung abgelehnt und nicht stillschweigend zurechtgebogen.
 *
 * Eine Lücke bleibt eine Lücke. Sie wird genannt, nicht geschlossen — ein Zeitraum ohne
 * Abrechnung kommt vor, und ihn zu verschweigen behauptete Vollständigkeit.
 */
final class BillingPeriodsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testAnOverlappingPeriodIsRefused(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit, '2025-12-01', '2026-11-30');

        $refusal = $this->periods()->refusalFor($unit, $this->day('2026-06-01'), $this->day('2027-05-31'));

        self::assertSame('billing.period.overlaps', $refusal);
    }

    public function testASingleSharedDayIsAlreadyAnOverlap(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit, '2025-12-01', '2026-11-30');

        // Der 30. November gehört noch zur ersten Periode: Beide Randtage zählen mit.
        self::assertSame(
            'billing.period.overlaps',
            $this->periods()->refusalFor($unit, $this->day('2026-11-30'), $this->day('2027-11-29')),
        );
        self::assertNull($this->periods()->refusalFor($unit, $this->day('2026-12-01'), $this->day('2027-11-30')));
    }

    public function testAnEndBeforeTheStartIsRefused(): void
    {
        self::bootKernel();

        self::assertSame(
            'billing.period.bad_range',
            $this->periods()->refusalFor($this->unit(), $this->day('2026-11-30'), $this->day('2026-11-29')),
        );
    }

    public function testThePeriodItselfDoesNotBlockItsOwnEditing(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $period = $this->period($unit, '2025-12-01', '2026-11-30');

        $refusal = $this->periods()->refusalFor($unit, $this->day('2025-12-01'), $this->day('2026-12-31'), $period->getId());

        self::assertNull($refusal);
    }

    public function testTheRunningPeriodIsTheOneCoveringToday(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $running = $this->period($unit, '2025-12-01', '2026-11-30');
        // Die zuletzt angelegte ist nicht die laufende: Vorbereiten verschiebt die Gegenwart nicht.
        $this->period($unit, '2026-12-01', '2027-11-30');

        self::assertSame($running->getId(), $this->periods()->currentFor($unit)?->getId());
    }

    public function testThePropertyHasNoPeriodWhenItsUnitsDisagree(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $first = $this->createUnit($property, 'Wohnung oben');
        $second = $this->createUnit($property, 'Wohnung unten');

        $this->period($first, '2025-12-01', '2026-11-30');
        $this->period($second, '2026-01-01', '2026-12-31');

        // Einen der beiden Zeiträume zu nennen wäre für die andere Wohnung falsch.
        self::assertNull($this->periods()->currentForProperty($property));
    }

    public function testAUnitWithoutAPeriodDoesNotContradict(): void
    {
        self::bootKernel();
        $property = $this->createProperty('Haus');
        $first = $this->createUnit($property, 'Wohnung oben');
        $this->createUnit($property, 'Wohnung unten');

        $period = $this->period($first, '2025-12-01', '2026-11-30');

        self::assertSame($period->getId(), $this->periods()->currentForProperty($property)?->getId());
    }

    public function testTheGapBetweenTwoPeriodsIsNamed(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit, '2024-12-01', '2025-11-30');
        $this->period($unit, '2026-01-01', '2026-12-31');

        $gaps = $this->periods()->gapsFor($unit);

        self::assertCount(1, $gaps);
        self::assertSame('2025-12-01', $gaps[0]->from->format('Y-m-d'));
        self::assertSame('2025-12-31', $gaps[0]->until->format('Y-m-d'));
        self::assertSame(31, $gaps[0]->days());
    }

    public function testSeamlessPeriodsLeaveNoGap(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit, '2024-12-01', '2025-11-30');
        $this->period($unit, '2025-12-01', '2026-11-30');

        self::assertSame([], $this->periods()->gapsFor($unit));
    }

    public function testTheSuggestionFollowsTheLastPeriodInTheSameLength(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->period($unit, '2025-12-01', '2026-11-30');

        $suggestion = $this->periods()->suggestNext($unit);

        self::assertSame('2026-12-01', $suggestion['startsOn']->format('Y-m-d'));
        self::assertSame('2027-11-30', $suggestion['endsOn']->format('Y-m-d'));
        self::assertSame('2026/2027', $suggestion['name']);
    }

    public function testTheFirstSuggestionStartsTodayAndRunsAYear(): void
    {
        self::bootKernel();

        $suggestion = $this->periods()->suggestNext($this->unit());

        self::assertSame('2026-06-15', $suggestion['startsOn']->format('Y-m-d'));
        self::assertSame('2027-06-14', $suggestion['endsOn']->format('Y-m-d'));
    }

    public function testClosingAndReopeningIsRecordedWithItsMoment(): void
    {
        self::bootKernel();
        $period = $this->period($this->unit(), '2025-12-01', '2026-11-30');

        $this->periods()->close($period);

        self::assertTrue($period->isClosed());
        self::assertSame('2026-06-15 12:00', $period->getClosedAt()?->format('Y-m-d H:i'));

        $this->periods()->reopen($period);

        self::assertFalse($period->isClosed());
        // Der Zeitpunkt bleibt stehen: Er gehört zur Geschichte dieser Periode, auch wenn
        // sie wieder offen ist. Ihn zu löschen ließe den Abschluss nie stattgefunden haben.
        self::assertSame('2026-06-15 12:00', $period->getClosedAt()?->format('Y-m-d H:i'));
    }

    private function period(Unit $unit, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($unit, $from.' bis '.$until, $this->day($from), $this->day($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 00:00:00', new \DateTimeZone('UTC'));
    }

    private function periods(): BillingPeriods
    {
        return new BillingPeriods($this->service(BillingPeriodRepository::class), $this->clock());
    }

    private function clock(): ClockInterface
    {
        return new MockClock('2026-06-15 12:00:00');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
