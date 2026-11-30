<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\DeviceHistory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ConsumptionColumn;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Service\ConsumptionComparison;
use App\Service\SettingService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Die Vergleichstabelle über die Abrechnungsjahre.
 *
 * Das Leitbeispiel: ein Raum, dessen abgerechnete Einheiten sich von einem
 * Jahr aufs nächste verdoppeln. Die Zahl selbst ist einfach; die Prüfungen hier betreffen
 * das, was daneben stehen muss.
 *
 * Leer ist nicht null. Ein Raum ohne Erfassungsgerät bekommt keinen Wert, keine Null
 * und keinen Prozentsatz.
 */
final class ConsumptionComparisonTest extends KernelTestCase
{
    use CreatesStructure;

    public function testTheCaseFromTheOriginalDescription(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $first = $this->period($unit, '2023/24', '2023-12-01', '2024-11-30');
        $second = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $first, '313');
        $this->reading($device, $second, '643');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));

        self::assertCount(2, $table->periods);
        self::assertCount(1, $table->rows);
        self::assertSame('313.000', $table->rows[0]->cells[0]->total?->amount);
        self::assertSame('643.000', $table->rows[0]->cells[1]->total?->amount);
        self::assertSame(330.0, $table->rows[0]->recent()->absolute());
        self::assertTrue($table->hasValues());
    }

    public function testARoomWithoutADeviceGetsAnEmptyCellAndNoZero(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $this->createRoom($unit, 'Abstellkammer');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device($unit, '11654649', $room), $period, '313');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $chamber = $this->rowOf($table->rows, 'Abstellkammer');

        self::assertNotNull($chamber);
        self::assertFalse($chamber->cells[0]->isMeasured());
        self::assertNull($chamber->cells[0]->total);
        self::assertFalse($chamber->hasValues());
    }

    public function testTheSumOverADeviceChangeIsOneCellAndMarked(): void
    {
        // Zwei Geräte, ein Raum, eine Periode: Wer nur das aktuelle liest, sieht die halbe
        // Wahrheit.
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $earlier = $this->device($unit, '11654649', $room, '2024-12-01', '2025-05-13');
        $later = $this->device($unit, '21956341', $room, '2025-05-13');
        $this->reading($earlier, $period, '284');
        $this->reading($later, $period, '138');
        $this->change($earlier, $later, '2025-05-13');

        $row = $this->rowOf($this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))->rows, 'Bad');

        self::assertNotNull($row);
        self::assertSame('422.000', $row->cells[0]->total?->amount);
        self::assertSame(2, $row->cells[0]->devices());
        self::assertTrue($row->cells[0]->deviceChange);
    }

    public function testAnEstimateIsCarriedIntoTheCell(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $reading = $this->reading($this->device($unit, '11654649', $room), $period, '284');
        $reading->setEstimated(true);
        $this->service(MeterReadingRepository::class)->save($reading);

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));

        self::assertTrue($table->rows[0]->cells[0]->estimated);
        self::assertTrue($table->hasEstimates());
    }

    public function testTheNormalisedColumnStandsBesideTheRawValue(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        // Zehn Monate gegen zwölf: genau der Fall, für den die zweite Spalte da ist.
        $short = $this->period($unit, '2023/24', '2023-12-01', '2024-09-30');
        $full = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $short, '313');
        $this->reading($device, $full, '643');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));

        self::assertTrue($table->lengthsDiffer);
        // Der Rohwert bleibt, was er ist — daneben steht der gerechnete.
        self::assertSame('313.000', $table->rows[0]->cells[0]->total?->amount);
        self::assertNotSame('313.000', $table->rows[0]->cells[0]->normalised?->amount);
        self::assertSame(30, $table->reference);
    }

    public function testEqualLengthsRaiseNoHint(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        self::assertFalse($this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))->lengthsDiffer);
    }

    public function testTheToleranceIsASetting(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        // Ein Schalttag Unterschied: 366 gegen 365 Tage, rund 0,3 Prozent.
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        self::assertFalse($this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))->lengthsDiffer);

        $this->service(SettingService::class)->set('billing.period_length_tolerance', '0', null);

        self::assertTrue($this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))->lengthsDiffer);
    }

    public function testTheSumRowAddsTheRoomsAndLeavesUnmeasuredPeriodsEmpty(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $living = $this->createRoom($unit, 'Wohnzimmer');
        $bath = $this->createRoom($unit, 'Bad');
        $first = $this->period($unit, '2023/24', '2023-12-01', '2024-11-30');
        $second = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device($unit, '11654649', $living), $second, '643');
        $this->reading($this->device($unit, '21956341', $bath), $second, '138');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));

        // Ohne eine einzige Messung bleibt auch die Summe leer — eine Null behauptete, das
        // Haus habe nicht geheizt.
        self::assertFalse($table->total->cells[0]->isMeasured());
        self::assertSame('781.000', $table->total->cells[1]->total?->amount);
        self::assertSame($first->getId(), $table->total->cells[0]->period->getId());
    }

    public function testDevicesWithoutARoomAreListedSeparately(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->createRoom($unit, 'Wohnzimmer');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device($unit, '9999'), $period, '42');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));
        $unassigned = null;

        foreach ($table->rows as $row) {
            if ($row->isUnassigned()) {
                $unassigned = $row;
            }
        }

        self::assertNotNull($unassigned);
        self::assertSame('42.000', $unassigned->cells[0]->total?->amount);
    }

    public function testWaterIsNotMixedIntoTheHeatingComparison(): void
    {
        // Kubikmeter und Verbrauchseinheiten in einer Zeile wären zwei Größen unter einer
        // Überschrift.
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Bad');
        $period = $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');
        $this->reading($this->device($unit, '11654649', $room), $period, '284');
        $this->reading($this->device($unit, 'W-1', $room, kind: MeterKind::HotWaterMeter), $period, '8.375');

        $table = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room));

        self::assertSame('284.000', $table->rows[0]->cells[0]->total?->amount);

        $water = $this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room), MeterKind::HotWaterMeter);
        $cell = $water->rows[0]->cells[0]->total;
        self::assertNotNull($cell);
        self::assertSame('8.375', $cell->amount);
        self::assertSame('m³', $cell->unit);
    }

    public function testAUnitWithoutPeriodsHasAnEmptyTable(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->createRoom($unit, 'Wohnzimmer');

        self::assertTrue($this->comparison()->forUnit($unit, ConsumptionSort::byColumn(ConsumptionColumn::Room))->isEmpty());
    }

    public function testASingleRoomYieldsTheSameNumbersAsTheTable(): void
    {
        // Zwei Wege zu denselben Zahlen ergäben irgendwann zwei Zahlen.
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Wohnzimmer');
        $device = $this->device($unit, '11654649', $room);
        $this->reading($device, $this->period($unit, '2023/24', '2023-12-01', '2024-11-30'), '313');
        $this->reading($device, $this->period($unit, '2024/25', '2024-12-01', '2025-11-30'), '643');

        $row = $this->comparison()->forRoom($room);

        self::assertSame('313.000', $row->cells[0]->total?->amount);
        self::assertSame('643.000', $row->cells[1]->total?->amount);
        self::assertSame(330.0, $row->recent()->absolute());
    }

    public function testARoomWithoutDevicesStillGetsItsPeriods(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $room = $this->createRoom($unit, 'Abstellkammer');
        $this->period($unit, '2024/25', '2024-12-01', '2025-11-30');

        $row = $this->comparison()->forRoom($room);

        self::assertCount(1, $row->cells);
        self::assertFalse($row->cells[0]->isMeasured());
    }

    /**
     * @param list<ConsumptionRow> $rows
     */
    private function rowOf(array $rows, string $name): ?ConsumptionRow
    {
        foreach ($rows as $row) {
            if ($row->room?->getName() === $name) {
                return $row;
            }
        }

        return null;
    }

    private function change(MeterDevice $removed, MeterDevice $installed, string $day): DeviceHistory
    {
        $change = new DeviceHistory($removed, $installed, new \DateTimeImmutable($day));
        $this->service(DeviceHistoryRepository::class)->save($change);

        return $change;
    }

    private function reading(MeterDevice $device, BillingPeriod $period, string $consumption): MeterReading
    {
        $reading = new MeterReading($device, $period, Quantity::of($consumption, $device->getKind()->unit()));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function device(
        Unit $unit,
        string $number,
        ?Room $room = null,
        ?string $installedOn = null,
        ?string $removedOn = null,
        MeterKind $kind = MeterKind::HeatCostAllocator,
    ): MeterDevice {
        $device = new MeterDevice($unit, $number, $kind);
        $device->setRoom($room);
        $device->setInstalledOn(null === $installedOn ? null : new \DateTimeImmutable($installedOn));
        $device->setRemovedOn(null === $removedOn ? null : new \DateTimeImmutable($removedOn));
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(Unit $unit, string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($unit, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function comparison(): ConsumptionComparison
    {
        return $this->service(ConsumptionComparison::class);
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
