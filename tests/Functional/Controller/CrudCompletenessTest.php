<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingDocument;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\Payment;
use App\Entity\Unit;
use App\Enum\CostKind;
use App\Enum\UserRole;
use App\Repository\BillingDocumentRepository;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Repository\PaymentRepository;
use App\Service\BillingDocumentReview;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Was sich anlegen lässt, lässt sich auch ändern und entfernen.
 *
 * Ein Datensatz ohne Weg zurück ist eine Falle. Wer einen Betrag vertippt und ihn nur
 * über die Datenbank berichtigen kann, berichtigt ihn nicht — und rechnet fortan mit der
 * falschen Zahl.
 *
 * Zwei Ausnahmen, beide begründet: Ein übernommenes Abrechnungsdokument bleibt, weil
 * Posten sich auf seine Fundstellen berufen. Das Änderungsprotokoll bleibt, weil ein
 * änderbares Protokoll keines ist.
 */
final class CrudCompletenessTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Unit $unitEntity;

    private BillingPeriod $period;

    public function testACostPostCanBeCorrected(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $cost = $this->cost('Grundkosten', '400.00');

        $client->request('GET', '/abrechnung/kosten/'.$cost->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', ['cost[amount]' => '412,40']);

        self::assertResponseRedirects('/abrechnung/'.$this->period->getId().'/kosten');
        self::assertSame('412.40', $this->service(CostRepository::class)->findForPeriod($this->period)[0]->getAmount()->amount);
    }

    public function testAClosedPeriodRefusesTheCorrection(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $cost = $this->cost('Grundkosten', '400.00');
        $this->period->close(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $this->service(BillingPeriodRepository::class)->save($this->period);

        $client->request('GET', '/abrechnung/kosten/'.$cost->getId().'/bearbeiten');

        self::assertResponseRedirects('/abrechnung/'.$this->period->getId().'/kosten');
    }

    public function testACostPostCanBeRemoved(): void
    {
        // Ein Posten, der gar nicht auf die Rechnung gehörte, muss weg — nicht auf null
        // gesetzt. Eine Null ist eine Aussage über die Höhe; hier gibt es nichts auszusagen.
        $client = $this->administratorClient();
        $this->prepare();
        $this->cost('Grundkosten', '400.00');

        $client->request('GET', '/abrechnung/'.$this->period->getId().'/kosten');
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/abrechnung/'.$this->period->getId().'/kosten');
        self::assertSame([], $this->service(CostRepository::class)->findForPeriod($this->period));
    }

    public function testAPeriodCanBeCorrected(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/abrechnung/'.$this->period->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', ['billing_period[name]' => 'Abrechnung 2024/2025, berichtigt']);

        self::assertResponseRedirects('/abrechnung/'.$this->period->getId());
        self::assertSame(
            'Abrechnung 2024/2025, berichtigt',
            $this->service(BillingPeriodRepository::class)->find($this->period->getId())?->getName(),
        );
    }

    public function testAClosedPeriodRefusesTheCorrectionOfItsOwnDates(): void
    {
        // Eine abgeschlossene Periode zu verschieben hieße, eine bereits verteilte Rechnung
        // nachträglich auf einen anderen Zeitraum zu beziehen.
        $client = $this->administratorClient();
        $this->prepare();
        $this->period->close(new \DateTimeImmutable('2026-01-15 10:00:00'));
        $this->service(BillingPeriodRepository::class)->save($this->period);

        $client->request('GET', '/abrechnung/'.$this->period->getId().'/bearbeiten');

        self::assertResponseRedirects('/abrechnung/'.$this->period->getId());
    }

    public function testAPaymentCanBeCorrected(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $payment = $this->payment('120.00');

        $client->request('GET', '/abschlag/'.$payment->getId().'/bearbeiten');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', ['payment[amount]' => '135,00']);

        self::assertResponseRedirects('/abschlag');
        self::assertSame('135.00', $this->service(PaymentRepository::class)->findForUnit($this->unitEntity)[0]->getAmount()->amount);
    }

    public function testAnUnadoptedDocumentCanBeRemoved(): void
    {
        // Eine versehentlich hochgeladene Datei nennt Namen, Anschrift und Verbrauch eines
        // Haushalts. Sie liegen zu lassen, weil es keinen Weg gibt, wäre die schlechtere
        // Auskunft.
        $client = $this->administratorClient();
        $this->prepare();
        $document = $this->document();

        $client->request('POST', '/abrechnung/dokumente/'.$document->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, $document),
        ]);

        self::assertResponseRedirects('/abrechnung/dokumente');
        self::assertSame(0, $this->service(BillingDocumentRepository::class)->count([]));
    }

    public function testAnAdoptedDocumentStays(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $document = $this->document();
        $document->adopt(new \DateTimeImmutable('2026-01-16 10:00:00'), null);
        $this->service(BillingDocumentRepository::class)->save($document);

        // Die Schaltfläche gibt es gar nicht erst — und der Dienst weigert sich auch dann,
        // wenn jemand die Adresse errät.
        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());

        self::assertSame(0, $crawler->filter('form[action$="/entfernen"]')->count());
        self::assertSame(
            'billing.document.refused.adopted_removal',
            $this->service(BillingDocumentReview::class)->remove($document),
        );
        self::assertSame(1, $this->service(BillingDocumentRepository::class)->count([]));
    }

    public function testAViewerReachesNoneOfTheseWays(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('crud-betrachter@example.org'));
        $this->prepare();
        $cost = $this->cost('Grundkosten', '400.00');

        $client->request('GET', '/abrechnung/kosten/'.$cost->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    private function prepare(): void
    {
        $this->unitEntity = $this->createUnit($this->createProperty('Haus'), 'Wohnung');
        $this->period = new BillingPeriod(
            $this->unitEntity,
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $this->service(BillingPeriodRepository::class)->save($this->period);
    }

    private function cost(string $name, string $amount): Cost
    {
        $category = new CostCategory($this->unitEntity->getProperty(), $name, CostKind::Base);
        $category->setDistributionKey('60/40');
        $this->service(CostCategoryRepository::class)->save($category);

        $cost = new Cost($this->period, $category, $name, Money::of($amount, 'EUR'));
        $this->service(CostRepository::class)->save($cost);

        return $cost;
    }

    private function payment(string $amount): Payment
    {
        $payment = new Payment($this->unitEntity, Money::of($amount, 'EUR'), new \DateTimeImmutable('2024-12-01'));
        $this->service(PaymentRepository::class)->save($payment);

        return $payment;
    }

    private function document(): BillingDocument
    {
        $document = new BillingDocument(
            $this->unitEntity,
            'abrechnung.pdf',
            str_repeat('b', 64),
            1024,
            new \DateTimeImmutable('2026-01-15 10:00:00'),
        );
        $document->setPeriod($this->period);
        $this->service(BillingDocumentRepository::class)->save($document);

        return $document;
    }

    /**
     * Das Formularmerkmal von der Seite, auf der die Schaltfläche steht.
     */
    private function tokenFor(KernelBrowser $client, BillingDocument $document): string
    {
        $crawler = $client->request('GET', '/abrechnung/dokumente/'.$document->getId());

        return (string) $crawler->filter('form[action$="/entfernen"] input[name="_token"]')->first()->attr('value');
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('crud-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
