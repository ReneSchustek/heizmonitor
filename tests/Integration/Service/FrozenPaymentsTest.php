<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Payment;
use App\Entity\Unit;
use App\Repository\BillingPeriodRepository;
use App\Repository\PaymentRepository;
use App\Service\BillingPeriods;
use App\Service\PaymentSchedule;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Money;
use App\ValueObject\PaymentSum;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261207230000;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

require_once __DIR__.'/../../../migrations/Version20261207230000.php';

/**
 * Die Abschläge einer abgeschlossenen Periode ändern sich nicht mehr.
 */
final class FrozenPaymentsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testALaterChangeDoesNotMoveTheSumOfAClosedPeriod(): void
    {
        self::bootKernel();
        [$period, $payment] = $this->periodWithPayment();
        $this->service(BillingPeriods::class)->close($period);

        $this->service(PaymentRepository::class)->remove($payment);

        self::assertSame('1200.00', $this->schedule()->forPeriod($period)->total->amount);

        $this->service(BillingPeriods::class)->reopen($period);

        // Offen gilt wieder, was heute eingetragen ist.
        self::assertSame('0.00', $this->schedule()->forPeriod($period)->total->amount);
    }

    public function testTheBackfillCountsLikeTheApplication(): void
    {
        self::bootKernel();
        [$period] = $this->periodWithPayment('2025-03-01');
        $period->close(new \DateTimeImmutable('2026-01-15'));
        $this->service(BillingPeriodRepository::class)->save($period);
        $expected = $this->schedule()->forPeriod($period);

        $manager = $this->service(EntityManagerInterface::class);
        $manager->getConnection()->executeStatement(Version20261207230000::BACKFILL);
        $manager->refresh($period);

        $frozen = $period->getFrozenPayments();
        self::assertInstanceOf(PaymentSum::class, $frozen);
        // Januar und Februar liegen vor dem ersten Satz und werden als Lücke genannt.
        self::assertSame($expected->toSnapshot(), $frozen->toSnapshot());
        self::assertSame(10, $frozen->months);
        self::assertCount(2, $frozen->missing);
    }

    /**
     * @return array{BillingPeriod, Payment}
     */
    private function periodWithPayment(string $validFrom = '2024-01-01'): array
    {
        $unit = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $period = new BillingPeriod($unit, '2025', new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-12-31'));
        $this->service(BillingPeriodRepository::class)->save($period);

        return [$period, $this->payment($unit, $validFrom)];
    }

    private function payment(Unit $unit, string $validFrom): Payment
    {
        $payment = new Payment($unit, Money::of('100.00', 'EUR'), new \DateTimeImmutable($validFrom));
        $this->service(PaymentRepository::class)->save($payment);

        return $payment;
    }

    private function schedule(): PaymentSchedule
    {
        return $this->service(PaymentSchedule::class);
    }
}
