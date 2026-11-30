<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\ForecastCheckpoint;
use App\Enum\ForecastConfidence;
use App\Enum\MeterKind;
use App\Repository\BillingPeriodRepository;
use App\Repository\ForecastRecordRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\UnitRepository;
use App\Service\ForecastDiary;
use App\Service\ForecastReviewService;
use App\Service\ForecastService;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Quantity;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Das Prognosetagebuch und die Bewertung, die darauf aufbaut.
 *
 * Ohne Mitschrift gibt es keine Bewertung. Beim Abschluss einer Periode ersetzt der
 * abgerechnete Wert den Zwischenstand; rückwirkend nachzurechnen, was ein Verfahren nach
 * einem Drittel gesagt hätte, hieße die Grundlage von damals zu erfinden. Diese Prüfstrecke
 * geht deshalb den ganzen Weg: mitschreiben, Periode abschließen, vergleichen.
 */
final class ForecastDiaryTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Unit $unitEntity;

    private Room $room;

    private MeterDevice $device;

    private BillingPeriod $running;

    public function testTheReachedCheckpointIsWrittenOncePerScope(): void
    {
        $this->prepare();

        $written = $this->diary('2024-02-19')->record($this->property);

        // Drei Verfahren, zweimal: für die Einheit und für den einen Raum.
        self::assertSame(6, $written);
        self::assertSame(6, $this->records()->count([]));
        self::assertSame(0, $this->diary('2024-02-19')->record($this->property));
    }

    public function testEachCheckpointGetsItsOwnEntries(): void
    {
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);

        // Nach zwei Dritteln der Periode ist der nächste Punkt erreicht.
        self::assertSame(6, $this->diary('2024-03-20')->record($this->property));
        self::assertCount(3, $this->records()->findBy(['checkpoint' => ForecastCheckpoint::Third, 'room' => null]));
        self::assertCount(3, $this->records()->findBy(['checkpoint' => ForecastCheckpoint::TwoThirds, 'room' => null]));
    }

    public function testTheEntriesKeepWhatTheMethodSaid(): void
    {
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);

        $entries = [];

        foreach ($this->records()->findBy(['room' => null]) as $record) {
            $entries[$record->getMethod()] = $record->getValue()->amount;
        }

        // Fünfzig von hundert Tagen, 500 Einheiten: linear das Doppelte, mit dem Tagesmittel
        // der Vorperiode 500 plus 50 mal zwei, und „wie zuletzt" 730 auf hundert Tage.
        self::assertSame('1000.000', $entries['linear']);
        self::assertSame('600.000', $entries['daily_average']);
        self::assertSame('200.000', $entries['previous_year']);
    }

    public function testAnEntryKeepsTheBasisItWasMadeOn(): void
    {
        // Ohne Tag und ohne Stützpunkte wäre ein Eintrag später nicht mehr einzuordnen.
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);

        $entry = $this->records()->findOneBy(['room' => null, 'method' => 'linear']);

        self::assertNotNull($entry);
        self::assertSame('2024-02-19', $entry->getRecordedOn()->format('Y-m-d'));
        self::assertSame(ForecastConfidence::Fair, $entry->getConfidence());
        self::assertSame(50, $entry->getSupportPoints());
        self::assertNotNull($entry->getId());
    }

    public function testAPeriodThatEndedWithoutAnAccountedValueIsNotJudged(): void
    {
        // Ohne eingetretenen Wert gibt es nichts zu vergleichen — und keine Abweichung von
        // null, die das beste Verfahren behauptete.
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);
        $this->removeReadingsOf($this->running);
        $this->running->close(new \DateTimeImmutable('2024-04-10'));
        $this->service(BillingPeriodRepository::class)->save($this->running);

        self::assertTrue($this->service(ForecastReviewService::class)->forUnit($this->unitEntity)->isEmpty());
    }

    public function testAClosedPeriodIsNotWrittenTo(): void
    {
        $this->prepare();
        $this->running->close(new \DateTimeImmutable('2024-04-10'));
        $this->service(BillingPeriodRepository::class)->save($this->running);

        self::assertSame(0, $this->diary('2024-02-19')->record($this->property));
    }

    public function testTheReviewComparesTheEntriesWithWhatCameAbout(): void
    {
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);
        $this->closeWithFinalReading('1100');

        $review = $this->service(ForecastReviewService::class)->forUnit($this->unitEntity);

        // Linear lag mit 1000 gegen 1100 am nächsten, „wie zuletzt" mit 200 am weitesten.
        self::assertSame('linear', $review->closest()?->method);
        self::assertSame(ForecastCheckpoint::Third, $review->closest()->checkpoint);
        self::assertEqualsWithDelta(9.09, $review->closest()->averageDeviation, 0.01);
        self::assertSame('previous_year', $review->scores[2]->method);
        // Zwei Prüfungen: eine für die Einheit, eine für den Raum. Beide sind eigene
        // Beobachtungen — die Einheit ist keine Summe ihrer Räume.
        self::assertSame(2, $review->closest()->checks);
    }

    public function testOnePeriodIsNoBasisForAJudgement(): void
    {
        $this->prepare();
        $this->diary('2024-02-19')->record($this->property);
        $this->closeWithFinalReading('1100');

        $review = $this->service(ForecastReviewService::class)->forUnit($this->unitEntity);

        self::assertSame(1, $review->periodsExamined);
        self::assertFalse($review->isMeaningful());
    }

    public function testWithoutEntriesThereIsNothingToJudge(): void
    {
        $this->prepare();
        $this->closeWithFinalReading('1100');

        self::assertTrue($this->service(ForecastReviewService::class)->forUnit($this->unitEntity)->isEmpty());
    }

    /**
     * Eine laufende Periode von hundert Tagen mit Zwischenstand und einer abgeschlossenen
     * Vorperiode — die Lage, in der drei Verfahren rechnen.
     */
    private function prepare(): void
    {
        self::bootKernel();
        $this->property = $this->createProperty('Haus');
        $this->unitEntity = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($this->unitEntity, 'Wohnzimmer');
        $this->device = $this->createDevice();

        $closed = $this->period('2023', '2023-01-01', '2023-12-31');
        $closed->close(new \DateTimeImmutable('2024-01-05'));
        $this->service(BillingPeriodRepository::class)->save($closed);
        $this->reading($closed, '730');

        $this->running = $this->period('2024', '2024-01-01', '2024-04-09');
        $this->reading($this->running, '500', '2024-02-19');
    }

    /**
     * Der Abschluss, wie er wirklich geschieht: Der abgerechnete Wert ersetzt den
     * Zwischenstand, und der Stichtag fällt weg.
     */
    private function closeWithFinalReading(string $consumption): void
    {
        $readings = $this->service(MeterReadingRepository::class);
        $reading = $readings->findForDeviceAndPeriod($this->device, $this->running);
        self::assertInstanceOf(MeterReading::class, $reading);
        $reading->setConsumption(Quantity::of($consumption, MeterKind::HeatCostAllocator->unit()));
        $reading->setRecordedOn(null);
        $readings->save($reading);

        $this->running->close(new \DateTimeImmutable('2024-04-10'));
        $this->service(BillingPeriodRepository::class)->save($this->running);
    }

    private function removeReadingsOf(BillingPeriod $period): void
    {
        $readings = $this->service(MeterReadingRepository::class);

        foreach ($readings->findForPeriod($period) as $reading) {
            $readings->remove($reading);
        }
    }

    private function diary(string $today): ForecastDiary
    {
        return new ForecastDiary(
            $this->service(UnitRepository::class),
            $this->service(BillingPeriodRepository::class),
            $this->service(ForecastService::class),
            $this->records(),
            new MockClock($today.' 04:30:00'),
        );
    }

    private function reading(BillingPeriod $period, string $consumption, ?string $recordedOn = null): MeterReading
    {
        $reading = new MeterReading($this->device, $period, Quantity::of($consumption, MeterKind::HeatCostAllocator->unit()));
        $reading->setRecordedOn(null === $recordedOn ? null : new \DateTimeImmutable($recordedOn));
        $this->service(MeterReadingRepository::class)->save($reading);

        return $reading;
    }

    private function createDevice(): MeterDevice
    {
        $device = new MeterDevice($this->unitEntity, '11654649', MeterKind::HeatCostAllocator);
        $device->setRoom($this->room);
        $this->service(MeterDeviceRepository::class)->save($device);

        return $device;
    }

    private function period(string $name, string $from, string $until): BillingPeriod
    {
        $period = new BillingPeriod($this->unitEntity, 'Abrechnung '.$name, new \DateTimeImmutable($from), new \DateTimeImmutable($until));
        $this->service(BillingPeriodRepository::class)->save($period);

        return $period;
    }

    private function records(): ForecastRecordRepository
    {
        return $this->service(ForecastRecordRepository::class);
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
