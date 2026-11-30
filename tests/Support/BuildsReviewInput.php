<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\MeterDevice;
use App\Entity\MeterReading;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Unit;
use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Enum\MeterKind;
use App\ValueObject\ChainDefect;
use App\ValueObject\Money;
use App\ValueObject\PaymentSum;
use App\ValueObject\Quantity;
use App\ValueObject\ReviewInput;
use App\ValueObject\ReviewThresholds;

/**
 * Eingaben für die Prüfregeln, ohne Datenbank.
 *
 * Die Zahlen der Testabrechnung sind rund und von Hand nachrechenbar: 400 € Grundkosten,
 * 600 € Verbrauchskosten, 1.000 € Gesamtbetrag, 1.020 € Vorauszahlungen, 20 € Guthaben. Wer
 * die Regeln ändert, sieht an der Prüfung, was er verändert hat.
 */
trait BuildsReviewInput
{
    /**
     * @param array<string, string> $fields   erkannte Werte je Feldschlüssel
     * @param list<Cost>            $costs
     * @param list<MeterReading>    $readings
     * @param list<MeterDevice>     $devices
     * @param list<Room>            $rooms
     * @param list<ChainDefect>     $defects
     */
    private function reviewInput(
        array $fields = [],
        array $costs = [],
        ?PaymentSum $payments = null,
        array $readings = [],
        array $devices = [],
        array $rooms = [],
        array $defects = [],
        ?Quantity $consumption = null,
        ?Quantity $previousConsumption = null,
        ?ReviewThresholds $thresholds = null,
    ): ReviewInput {
        return new ReviewInput(
            $this->reviewPeriod(),
            [] === $fields ? null : $this->reviewDocument(),
            $this->valuesFor($fields),
            $costs,
            $payments ?? $this->payments('1020.00'),
            $readings,
            $devices,
            $rooms,
            $defects,
            $consumption,
            $previousConsumption,
            $thresholds ?? $this->thresholds(),
        );
    }

    /**
     * Die Angaben einer vollständigen, in sich stimmigen Abrechnung.
     *
     * @return array<string, string>
     */
    private function soundFields(): array
    {
        return [
            BillingField::PeriodStart->value => '2024-12-01',
            BillingField::PeriodEnd->value => '2025-11-30',
            BillingField::BaseCosts->value => '400.00',
            BillingField::ConsumptionCosts->value => '600.00',
            BillingField::TotalCosts->value => '1000.00',
            BillingField::AdvancePayments->value => '1020.00',
            BillingField::Credit->value => '20.00',
            BillingField::DistributionKey->value => '60/40',
        ];
    }

    /**
     * @param list<string> $disabled
     */
    private function thresholds(string $rounding = '0.50', int $estimateShare = 25, int $jump = 30, array $disabled = []): ReviewThresholds
    {
        return new ReviewThresholds(Money::of($rounding, 'EUR'), $estimateShare, $jump, $disabled);
    }

    private function payments(string $total, int $months = 12, int $missing = 0): PaymentSum
    {
        $gaps = [];

        for ($index = 0; $index < $missing; ++$index) {
            $gaps[] = new \DateTimeImmutable(\sprintf('2025-%02d-01', $index + 1));
        }

        return new PaymentSum(Money::of($total, 'EUR'), Money::zero('EUR'), Money::zero('EUR'), $months, $gaps);
    }

    private function cost(string $name, CostKind $kind, string $amount, ?string $key = '60/40'): Cost
    {
        $category = new CostCategory($this->reviewProperty(), $name, $kind);
        $category->setDistributionKey($key);

        return new Cost($this->reviewPeriod(), $category, $name, Money::of($amount, 'EUR'));
    }

    private function reading(Room $room, string $consumption, bool $estimated = false): MeterReading
    {
        $device = new MeterDevice($this->reviewUnit(), 'HKV-'.$room->getName(), MeterKind::HeatCostAllocator);
        $device->setRoom($room);

        $reading = new MeterReading($device, $this->reviewPeriod(), Quantity::of($consumption));
        $reading->setEstimated($estimated);

        return $reading;
    }

    private function reviewRoom(string $name, int $id): Room
    {
        $room = new Room($this->reviewUnit(), $name, 0);
        $property = new \ReflectionProperty($room, 'id');
        $property->setValue($room, $id);

        return $room;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, list<BillingDocumentValue>>
     */
    private function valuesFor(array $fields): array
    {
        $values = [];

        foreach ($fields as $key => $raw) {
            $values[$key][] = $this->documentValue(BillingField::from($key), $raw);
        }

        return $values;
    }

    /**
     * Ein erkannter und bestätigter Wert.
     *
     * Bestätigt, weil nur bestätigte Werte zählen. Ein erkannter Wert gilt erst, wenn
     * jemand ihn in der Prüfmaske durchgesehen hat; die Prüfung rechnet mit nichts anderem.
     */
    private function documentValue(BillingField $field, string $raw, int $sequence = 0): BillingDocumentValue
    {
        $value = BillingDocumentValue::detected($this->reviewDocument(), $field, $sequence, 1, $raw, $raw);
        $value->confirm();

        return $value;
    }

    private function reviewDocument(): BillingDocument
    {
        static $document = null;

        return $document ??= new BillingDocument(
            $this->reviewUnit(),
            'abrechnung.pdf',
            str_repeat('a', 64),
            1024,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
    }

    private function reviewPeriod(): BillingPeriod
    {
        static $period = null;

        return $period ??= new BillingPeriod(
            $this->reviewUnit(),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
    }

    private function reviewUnit(): Unit
    {
        static $unit = null;

        return $unit ??= new Unit($this->reviewProperty(), 'Wohnung');
    }

    private function reviewProperty(): Property
    {
        static $property = null;

        return $property ??= new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04'));
    }
}
