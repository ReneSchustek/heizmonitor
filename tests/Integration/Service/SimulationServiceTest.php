<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\SimulationPoints;
use App\Service\SimulationService;
use App\Tests\Support\BuildsSimulationSeries;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use App\ValueObject\SimulationRequest;
use App\ValueObject\SimulationResult;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Simulation über den echten Bestand.
 *
 * Die Zahlen der Reihe sind von Hand nachrechenbar gewählt. Bei 22 Grad braucht der Raum
 * 60 Heizminuten je Heizgradtag, bei 20 Grad deren 30 — zwei Grad weniger halbieren die
 * Heizdauer.
 *
 * Die Ablehnungen sind so wichtig wie die Rechnung. Eine Faustformel bei zu dünner
 * Datenlage sähe aus wie eine Messung und wäre eine Erfindung.
 */
final class SimulationServiceTest extends KernelTestCase
{
    use BuildsSimulationSeries;

    public function testItEstimatesTheChangeOneCanCheckByHand(): void
    {
        $this->prepare();

        // Der Raum lief zuletzt auf 22 Grad. Über 30 Tage zu je zehn Heizgradtagen sind das
        // 300 Heizgradtage: bei 60 Minuten je Heizgradtag 300 Stunden, bei 30 nur 150.
        $result = $this->simulate(20.0);
        $room = $result->available()[0];

        self::assertTrue($result->isAvailable());
        self::assertSame(300.0, $result->degreeDays);
        self::assertEqualsWithDelta(22.0, $room->currentTarget, 0.0001);
        self::assertEqualsWithDelta(300.0, $room->estimate(false)->hours, 0.0001);
        self::assertEqualsWithDelta(150.0, $room->estimate(true)->hours, 0.0001);
        self::assertEqualsWithDelta(-150.0, $result->changeHours(), 0.0001);
        self::assertEqualsWithDelta(-50.0, $result->changePercent(), 0.0001);
        self::assertTrue($result->savesTime());
    }

    public function testASeriesOnTheLineHasNoBand(): void
    {
        $this->prepare();

        // Beide Sollwerte liegen genau auf der Geraden — es gibt nichts zu streuen.
        self::assertEqualsWithDelta(0.0, $this->simulate(20.0)->total(false)->band, 0.0001);
    }

    public function testASimulatedTargetOutsideTheObservedRangeIsMarked(): void
    {
        $this->prepare();

        $room = $this->simulate(18.0)->available()[0];

        // Zwischen 20 und 22 Grad gemessen zu haben sagt wenig über 18 Grad.
        self::assertFalse($room->isCovered(18.0));
        self::assertTrue($room->isCovered(21.0));
    }

    public function testASeriesWithoutSpreadIsRefusedWithItsReason(): void
    {
        // Wer immer 21 Grad eingestellt hatte, liefert keine Grundlage für 20 Grad.
        $this->prepare(spread: false);

        $result = $this->simulate(20.0);

        self::assertTrue($result->isEmpty());
        self::assertSame('simulation.refused.too_little_spread', $result->withoutModel()[0]->model->refusal);
    }

    public function testTooFewDaysAreRefusedWithTheirReason(): void
    {
        $this->prepare(days: 10);

        self::assertSame('simulation.refused.too_few_points', $this->simulate(20.0)->withoutModel()[0]->model->refusal);
    }

    public function testARoomWithoutAMeasuredTargetIsRefused(): void
    {
        $this->prepare();
        $other = $this->createRoom($this->unit, 'Abstellkammer');

        $result = $this->simulations()->simulate(new SimulationRequest([$other], 20.0, $this->today(), $this->today()->modify('+30 days'), self::MEAN));

        self::assertSame('simulation.refused.no_current_target', $result->withoutModel()[0]->model->refusal);
    }

    public function testWithoutAnyOutsideTemperatureNothingIsEstimated(): void
    {
        $this->prepare();

        // Ohne angenommene Temperatur und ohne Vorjahresreihe: Ein geratenes Mittel wäre die
        // Grundlage jeder Zahl auf der Seite.
        $result = $this->simulations()->simulate(
            new SimulationRequest([$this->room], 20.0, $this->today(), $this->today()->modify('+30 days')),
        );

        self::assertFalse($result->isAvailable());
        self::assertSame('simulation.refused.no_outside_temperature', $result->refusal);
    }

    public function testTheLastYearMeanIsTheDefaultAssumption(): void
    {
        $this->prepare();
        $from = $this->today()->modify('+40 days');
        $this->weatherBetween($from->modify('-1 year'), 10, 4.0);

        $result = $this->simulations()->simulate(new SimulationRequest([$this->room], 20.0, $from, $from->modify('+10 days')));

        self::assertTrue($result->assumedFromLastYear);
        self::assertEqualsWithDelta(4.0, $result->assumedMean, 0.0001);
        // Vier Grad draußen, Bezug 20: 16 Heizgradtage je Tag über zehn Tage.
        self::assertEqualsWithDelta(160.0, $result->degreeDays, 0.0001);
    }

    public function testAMildPeriodHasNoHeatingDegreeDaysAndThereforeNoHours(): void
    {
        $this->prepare();

        // Achtzehn Grad liegt über der Heizgrenze — an solchen Tagen wird nicht geheizt.
        $result = $this->simulate(20.0, 18.0);

        self::assertSame(0.0, $result->degreeDays);
        self::assertSame(0.0, $result->total(false)->hours);
        self::assertSame(0.0, $result->changeHours());
        self::assertNull($result->changePercent());
    }

    public function testWithoutAnyRoomNothingIsFetchedAndNothingIsEstimated(): void
    {
        $this->prepare();
        $points = $this->service(SimulationPoints::class);

        // Eine Abfrage über null Räume hätte keine Zeitzone und keine Kennungen — sie
        // unterbleibt, statt mit einer leeren Liste in die Datenbank zu gehen.
        self::assertSame([], $points->forRooms([], $this->today()->modify('-1 year'), $this->today()));
        self::assertSame([], $points->latestTargets([]));

        $result = $this->simulations()->simulate(
            new SimulationRequest([], 20.0, $this->today(), $this->today()->modify('+30 days'), self::MEAN),
        );

        self::assertTrue($result->isEmpty());
        self::assertSame([], $result->rooms);
    }

    public function testWithoutAnyRoomThereIsNoPreviousYearEither(): void
    {
        $this->prepare();

        $result = $this->simulations()->simulate(
            new SimulationRequest([], 20.0, $this->today(), $this->today()->modify('+30 days')),
        );

        self::assertSame('simulation.refused.no_outside_temperature', $result->refusal);
    }

    public function testWithoutAClosedPeriodThereIsNoAmount(): void
    {
        $this->prepare();

        self::assertSame('simulation.cost.refused.no_closed_period', $this->simulate(20.0)->costs->refusal);
    }

    public function testAnIncompleteCostStructureGivesNoAmount(): void
    {
        $this->prepare();
        $this->closedPeriod(withCosts: false);

        self::assertSame('simulation.cost.refused.incomplete', $this->simulate(20.0)->costs->refusal);
    }

    public function testWithoutHeatingActivityInThePeriodThereIsNoScale(): void
    {
        $this->prepare();
        // Eine Periode, die lange vor der Messreihe liegt: Kosten ja, Heizaktivität nein.
        $this->closedPeriod(from: $this->today()->modify('-3 years'), until: $this->today()->modify('-2 years'));

        self::assertSame('simulation.cost.refused.no_activity', $this->simulate(20.0)->costs->refusal);
    }

    public function testRoomsFromTwoUnitsGetNoCommonAmount(): void
    {
        $this->prepare();
        $second = $this->createRoom($this->createUnit($this->unit->getProperty(), 'Einliegerwohnung'), 'Kammer');

        $result = $this->simulations()->simulate(new SimulationRequest(
            [$this->room, $second],
            20.0,
            $this->today(),
            $this->today()->modify('+30 days'),
            self::MEAN,
        ));

        self::assertSame('simulation.cost.refused.mixed_units', $result->costs->refusal);
    }

    public function testTheAmountIsARangeInWholeUnitsAndNotToTheCent(): void
    {
        $this->prepare();
        $this->closedPeriod();

        // 225 Heizstunden in der Periode zu 450 Euro Verbrauchskosten: zwei Euro je Stunde.
        // Bei 150 gesparten Stunden sind das 300 Euro — und keine Spanne, weil die Reihe
        // genau auf der Geraden liegt.
        $costs = $this->simulate(20.0)->costs;

        self::assertTrue($costs->isAvailable());
        self::assertTrue($costs->saves);
        self::assertSame('simulation.cost.saved', $costs->directionLabel());
        self::assertEqualsWithDelta(225.0, $costs->basisHours, 0.0001);
        self::assertSame('450.00', $costs->basisCosts?->amount);
        self::assertSame('300.00', $costs->lower?->amount);
        self::assertSame('300.00', $costs->upper?->amount);
        self::assertFalse($costs->includesNothing());
    }

    public function testAWarmerTargetShowsUpAsAdditionalCosts(): void
    {
        $this->prepare();
        $this->closedPeriod();

        $costs = $this->simulate(24.0)->costs;

        self::assertFalse($costs->saves);
        self::assertSame('simulation.cost.added', $costs->directionLabel());
    }

    public function testNoSimulationResultIsEverStored(): void
    {
        $this->prepare();
        $this->simulate(20.0);

        $tables = $this->service(Connection::class)->fetchFirstColumn(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name LIKE '%simulation%'",
        );

        // Eine Simulation ist keine Messung. Gäbe es einen Ort, an dem sie liegt, fände sie
        // über kurz oder lang den Weg in eine Auswertung.
        self::assertSame([], $tables);
    }

    private function prepare(bool $spread = true, int $days = self::DAYS): void
    {
        self::bootKernel();
        $this->buildSeries($spread, $days);
    }

    private function simulations(): SimulationService
    {
        return $this->service(SimulationService::class);
    }

    private function simulate(float $target, float $mean = self::MEAN): SimulationResult
    {
        return $this->simulations()->simulate(new SimulationRequest(
            [$this->room],
            $target,
            $this->today(),
            $this->today()->modify(\sprintf('+%d days', self::DAYS)),
            $mean,
        ));
    }

    /**
     * Eine abgeschlossene Periode mit vollständiger Kostenstruktur.
     */
    private function closedPeriod(bool $withCosts = true, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $until = null): BillingPeriod
    {
        $period = new BillingPeriod(
            $this->unit,
            'Abrechnung',
            $from ?? $this->today()->modify('-90 days'),
            $until ?? $this->today()->modify('-1 day'),
        );
        $period->close($this->today());
        $this->service(BillingPeriodRepository::class)->save($period);

        if ($withCosts) {
            $this->costFor($period, 'Grundkosten', CostKind::Base, '150.00');
            $this->costFor($period, 'Verbrauchskosten', CostKind::Consumption, '450.00');
            $this->readingFor($period);
        }

        return $period;
    }

    private function costFor(BillingPeriod $period, string $name, CostKind $kind, string $amount): void
    {
        $category = new CostCategory($this->unit->getProperty(), $name, $kind);
        $category->setDistributionKey('70/30');
        $this->service(CostCategoryRepository::class)->save($category);

        $this->service(CostRepository::class)->save(new Cost($period, $category, $name, Money::of($amount, 'EUR')));
    }

    private function readingFor(BillingPeriod $period): void
    {
        $device = new MeterDevice($this->unit, 'HKV-1', MeterKind::HeatCostAllocator);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        $this->service(MeterReadingRepository::class)->save(
            new MeterReading($device, $period, Quantity::of('600', $device->getKind()->unit())),
        );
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
