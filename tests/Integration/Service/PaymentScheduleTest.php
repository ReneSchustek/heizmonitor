<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BillingPeriod;
use App\Entity\Payment;
use App\Entity\Unit;
use App\Repository\PaymentRepository;
use App\Service\PaymentSchedule;
use App\Tests\Support\CreatesStructure;
use App\ValueObject\Money;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Die Abschlagssumme über einen Zeitraum.
 *
 * Sie muss sich von Hand nachrechnen lassen. Wer eine Abrechnung prüft, zählt zwölf
 * Monatsbeträge zusammen; eine Summe, die anders zustande kommt, hilft ihm nicht. Die Regel
 * lautet deshalb: Für jeden Monatsersten im Zeitraum zählt der Satz, der an diesem Tag galt.
 *
 * Eine Lücke wird gemeldet, nicht gefüllt. Sonst sähe die Summe vollständig aus, ohne es
 * zu sein — und das ist schlimmer als eine offen genannte Lücke.
 */
final class PaymentScheduleTest extends KernelTestCase
{
    use CreatesStructure;

    public function testEveryFirstOfTheMonthCountsOnce(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->payment($unit, '2025-12-01', '120.00');

        $sum = $this->schedule()->between($unit, $this->day('2025-12-01'), $this->day('2026-11-30'), 'EUR');

        self::assertSame(12, $sum->months);
        self::assertSame('1440.00', $sum->total->amount);
        self::assertTrue($sum->isComplete());
    }

    public function testAChangeInTheMiddleCountsFromTheNextFirst(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        // Ein Satz bis Ende Juli, danach ein höherer: acht Monate zu 120, vier zu 150.
        $old = $this->payment($unit, '2025-12-01', '120.00');
        $old->endAt($this->day('2026-07-31'));
        $this->payments()->save($old);
        $this->payment($unit, '2026-08-01', '150.00');

        $sum = $this->schedule()->between($unit, $this->day('2025-12-01'), $this->day('2026-11-30'), 'EUR');

        self::assertSame(12, $sum->months);
        // 8 × 120,00 + 4 × 150,00 — genau das, was der Kontoauszug zeigt.
        self::assertSame('1560.00', $sum->total->amount);
    }

    public function testAChangeMidMonthTakesEffectOnTheNextFirst(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        $old = $this->payment($unit, '2026-01-01', '100.00');
        $old->endAt($this->day('2026-03-14'));
        $this->payments()->save($old);
        $this->payment($unit, '2026-03-15', '200.00');

        // Januar, Februar und März zählen mit 100 — am 1. März galt noch der alte Satz.
        $sum = $this->schedule()->between($unit, $this->day('2026-01-01'), $this->day('2026-03-31'), 'EUR');

        self::assertSame('300.00', $sum->total->amount);
    }

    public function testAMonthWithoutARateIsNamedAndNotBridged(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        $first = $this->payment($unit, '2026-01-01', '100.00');
        $first->endAt($this->day('2026-01-31'));
        $this->payments()->save($first);
        $this->payment($unit, '2026-04-01', '100.00');

        $sum = $this->schedule()->between($unit, $this->day('2026-01-01'), $this->day('2026-04-30'), 'EUR');

        self::assertSame(2, $sum->months);
        self::assertSame('200.00', $sum->total->amount);
        self::assertFalse($sum->isComplete());
        self::assertSame(
            ['2026-02-01', '2026-03-01'],
            array_map(static fn (\DateTimeImmutable $day): string => $day->format('Y-m-d'), $sum->missing),
        );
    }

    public function testOnlyNamedSharesAreSummed(): void
    {
        self::bootKernel();
        $unit = $this->unit();

        $withShares = $this->payment($unit, '2026-01-01', '150.00');
        $withShares->setWaterAmount(Money::of('30.00', 'EUR'));
        $withShares->setHeatingAmount(Money::of('100.00', 'EUR'));
        $withShares->endAt($this->day('2026-01-31'));
        $this->payments()->save($withShares);

        // Der zweite Satz nennt keine Anteile. Sie zu schätzen wäre erfunden.
        $this->payment($unit, '2026-02-01', '150.00');

        $sum = $this->schedule()->between($unit, $this->day('2026-01-01'), $this->day('2026-02-28'), 'EUR');

        self::assertSame('300.00', $sum->total->amount);
        self::assertSame('30.00', $sum->water->amount);
        self::assertSame('100.00', $sum->heating->amount);
        self::assertSame('20.00', $withShares->rest()->amount);
    }

    public function testANewRateEndsTheOpenOneTheDayBefore(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $open = $this->payment($unit, '2026-01-01', '100.00');

        $this->schedule()->replace(new Payment($unit, Money::of('130.00', 'EUR'), $this->day('2026-06-01')));

        self::assertSame('2026-05-31', $open->getValidUntil()?->format('Y-m-d'));
        // Der Betrag des alten Satzes bleibt: Die Vergangenheit ändert sich nicht.
        self::assertSame('100.00', $open->getAmount()->amount);
    }

    public function testAnOlderRateDoesNotCutOffTheOpenOne(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $open = $this->payment($unit, '2026-06-01', '130.00');

        // Wer eine ältere Zahlung nachträgt, will die jüngere nicht abschneiden.
        $this->schedule()->replace(new Payment($unit, Money::of('100.00', 'EUR'), $this->day('2026-01-01')));

        self::assertNull($open->getValidUntil());
    }

    public function testThePeriodSumUsesTheCurrencyOfTheProperty(): void
    {
        self::bootKernel();
        $unit = $this->unit();
        $this->payment($unit, '2025-12-01', '120.00');

        $period = new BillingPeriod($unit, 'Abrechnung 2025/2026', $this->day('2025-12-01'), $this->day('2026-11-30'));

        $sum = $this->schedule()->forPeriod($period);

        self::assertSame('EUR', $sum->total->currency);
        self::assertSame('1440.00', $sum->total->amount);
    }

    private function payment(Unit $unit, string $from, string $amount): Payment
    {
        $payment = new Payment($unit, Money::of($amount, 'EUR'), $this->day($from));
        $this->payments()->save($payment);

        return $payment;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 00:00:00', new \DateTimeZone('UTC'));
    }

    private function schedule(): PaymentSchedule
    {
        return new PaymentSchedule($this->payments(), new MockClock('2026-06-15 12:00:00'));
    }

    private function payments(): PaymentRepository
    {
        return $this->service(PaymentRepository::class);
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
