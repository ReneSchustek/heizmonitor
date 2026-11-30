<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Payment;
use App\Entity\Unit;
use App\Enum\UserRole;
use App\Repository\PaymentRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Abschläge in der Oberfläche.
 *
 * Eine Änderung überschreibt nichts. Sie beendet den bisherigen Satz am Tag davor und
 * legt einen neuen an — sonst wäre die Summe des letzten Jahres nach der nächsten Erhöhung
 * eine andere, ohne dass sich an der Vergangenheit etwas geändert hätte.
 */
final class PaymentControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('abschlag-betrachter@example.org'));

        $client->request('GET', '/abschlag');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAUnitWithoutAnInstalmentSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->unit();

        $crawler = $client->request('GET', '/abschlag');

        self::assertResponseIsSuccessful();
        // Keine Zahl ohne Grundlage: „kein Abschlag hinterlegt" statt einer Null.
        self::assertStringContainsString('Für heute ist kein Abschlag hinterlegt', $crawler->filter('.card')->text());
    }

    public function testAnInstalmentIsRecordedWithItsShares(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $crawler = $client->request('GET', '/abschlag/neu/'.$unit->getId());
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form(), [
            'payment[amount]' => '128,50',
            'payment[waterAmount]' => '30,00',
            'payment[heatingAmount]' => '80,00',
            'payment[validFrom]' => '2026-01-01',
        ]);

        $payments = $this->payments()->findForUnit($unit);

        self::assertCount(1, $payments);
        self::assertSame('128.50', $payments[0]->getAmount()->amount);
        // Der Rest wird ausgewiesen und nicht verteilt.
        self::assertSame('18.50', $payments[0]->rest()->amount);
        self::assertNull($payments[0]->getValidUntil());
    }

    public function testAChangeEndsTheRunningRateInsteadOfOverwritingIt(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $this->payment($unit, '2026-01-01', '100.00');

        $crawler = $client->request('GET', '/abschlag/neu/'.$unit->getId());
        // Das Formular nennt den Satz, den es beendet — wer das nicht sieht, hält es für
        // eine Änderung des alten Betrags.
        self::assertStringContainsString('Beendet den bisherigen Satz', $crawler->filter('main .card .hint')->text());

        $client->submit($crawler->filter('form')->form(), [
            'payment[amount]' => '130,00',
            'payment[validFrom]' => '2026-06-01',
        ]);

        $payments = $this->payments()->findForUnit($unit);

        self::assertCount(2, $payments);
        $old = array_values(array_filter(
            $payments,
            static fn (Payment $payment): bool => '100.00' === $payment->getAmount()->amount,
        ));

        self::assertSame('2026-05-31', $old[0]->getValidUntil()?->format('Y-m-d'));
    }

    public function testAnAmountThatIsNoNumberIsRefused(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();

        $crawler = $client->request('GET', '/abschlag/neu/'.$unit->getId());
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'payment[amount]' => 'etwa hundert',
            'payment[validFrom]' => '2026-01-01',
        ]);

        self::assertSame([], $this->payments()->findForUnit($unit));
        self::assertStringContainsString('Nachkommastellen', $crawler->filter('form')->text());
    }

    public function testAWronglyRecordedRateCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $unit = $this->unit();
        $payment = $this->payment($unit, '2026-01-01', '100.00');

        $crawler = $client->request('GET', '/abschlag');
        $client->submit($crawler->filter('form[action="/abschlag/'.$payment->getId().'/entfernen"]')->form());

        // Ein Satz ist keine Zahlung, sondern die Angabe darüber: Ein Vertipper darf verschwinden.
        self::assertSame([], $this->payments()->findForUnit($unit));
    }

    public function testARateOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Erstes Haus');
        $other = $this->createUnit($this->createProperty('Zweites Haus'), 'Fremde Wohnung');

        $client->request('GET', '/abschlag');
        $client->request('GET', '/abschlag/neu/'.$other->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    private function payment(Unit $unit, string $from, string $amount): Payment
    {
        $payment = new Payment($unit, Money::of($amount, 'EUR'), new \DateTimeImmutable($from));
        $this->payments()->save($payment);

        return $payment;
    }

    private function unit(): Unit
    {
        return $this->createUnit($this->createProperty('Haus'), 'Wohnung');
    }

    private function payments(): PaymentRepository
    {
        return $this->service(PaymentRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('abschlag-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
