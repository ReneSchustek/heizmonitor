<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\Property;
use App\Enum\CostKind;
use App\Enum\UserRole;
use App\Repository\BillingPeriodRepository;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Money;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Kostenarten in der Oberfläche.
 *
 * Nichts davon steht im Programm. Die Vorschläge sind Vorschläge: Sie werden nicht bei
 * der Einrichtung angelegt, und wer eine Abrechnung mit anderen Positionen hat, fängt mit
 * einer leeren Liste an.
 *
 * Eine Kostenart mit Posten wird abgeschaltet, nicht gelöscht. Sonst verschwände die
 * Einordnung einer Abrechnung, die es weiterhin gibt.
 */
final class CostCategoryControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('kostenart-betrachter@example.org'));

        $client->request('GET', '/abrechnung/kostenarten');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheSuggestionsAreOfferedButNotCreated(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/abrechnung/kostenarten');

        self::assertResponseIsSuccessful();
        // Sechs ungefragt angelegte Kostenarten stünden bei jedem herum, der sie nie wollte.
        self::assertSame([], $this->categories()->findFor($property));
        self::assertCount(1, $crawler->filter('.empty-state'));
        self::assertCount(6, $crawler->filter('form[action^="/abrechnung/kostenarten/vorlage/"]'));
    }

    public function testASuggestionBecomesAnOrdinaryCategory(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/abrechnung/kostenarten');
        $client->submit($crawler->filter('form[action="/abrechnung/kostenarten/vorlage/water_warm"]')->form());

        $categories = $this->categories()->findFor($property);

        self::assertCount(1, $categories);
        self::assertSame('Warmwasser', $categories[0]->getName());
        self::assertSame(CostKind::Consumption, $categories[0]->getKind());
        // Der Verteilerschlüssel ist ein Vorschlag im Wortlaut, kein Rechenweg.
        self::assertSame('70 % nach Verbrauch, 30 % nach Wohnfläche', $categories[0]->getDistributionKey());
        // Von da an ist sie eine gewöhnliche Kostenart und lässt sich ändern.
        self::assertResponseRedirects('/abrechnung/kostenarten/'.$categories[0]->getId().'/bearbeiten');
    }

    public function testTheSameSuggestionDoesNotCreateASecondCategory(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $selector = 'form[action="/abrechnung/kostenarten/vorlage/water_warm"]';

        $client->submit($client->request('GET', '/abrechnung/kostenarten')->filter($selector)->form());
        $client->submit($client->request('GET', '/abrechnung/kostenarten')->filter($selector)->form());

        $categories = $this->categories()->findFor($property);
        self::assertCount(1, $categories);
        self::assertResponseRedirects('/abrechnung/kostenarten/'.$categories[0]->getId().'/bearbeiten');
    }

    public function testACategoryCanBeCreatedAndChanged(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/abrechnung/kostenarten/neu');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form(), [
            'cost_category[name]' => 'Schornsteinfeger',
            'cost_category[kind]' => CostKind::Base->value,
            'cost_category[distributionKey]' => '100 % nach Wohnfläche',
        ]);

        $categories = $this->categories()->findFor($property);
        self::assertCount(1, $categories);
        self::assertSame(CostKind::Base, $categories[0]->getKind());

        $crawler = $client->request('GET', '/abrechnung/kostenarten/'.$categories[0]->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), [
            'cost_category[name]' => 'Schornsteinfeger und Wartung',
            'cost_category[kind]' => CostKind::Base->value,
        ]);

        // Frisch gelesen: Der Kern wird zwischen zwei Anfragen neu gestartet, und das
        // Objekt aus der ersten weiß nichts von der Änderung in der zweiten.
        self::assertSame('Schornsteinfeger und Wartung', $this->categories()->findFor($property)[0]->getName());
    }

    public function testACategoryWithoutCostsIsRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $category = $this->category($property, 'Wartung');

        $client->submit($this->removeForm($client, $category));

        self::assertSame([], $this->categories()->findFor($property));
    }

    public function testACategoryWithCostsStaysAndSaysWhy(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $category = $this->category($property, 'Wartung');
        $this->cost($property, $category);

        $crawler = $client->submit($this->removeForm($client, $category));
        $crawler = $client->followRedirect();

        self::assertCount(1, $this->categories()->findFor($property));
        self::assertStringContainsString('abschalten', $crawler->filter('.notice--error')->text());
    }

    public function testASwitchedOffCategoryStaysInTheListAndOutOfTheChoice(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $category = $this->category($property, 'Alte Umlage');
        $category->setActive(false);
        $this->categories()->save($category);

        $crawler = $client->request('GET', '/abrechnung/kostenarten');

        // Sie bleibt sichtbar — die Posten, die an ihr hängen, gibt es weiterhin.
        self::assertStringContainsString('Alte Umlage', $crawler->filter('table')->text());
        self::assertStringContainsString('abgeschaltet', $crawler->filter('table')->text());
    }

    public function testACategoryOfAnotherPropertyIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Erstes Haus');
        $category = $this->category($this->createProperty('Zweites Haus'), 'Fremde Umlage');

        $client->request('GET', '/abrechnung/kostenarten');
        $client->request('GET', '/abrechnung/kostenarten/'.$category->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * Das Löschformular von der Seite holen — mit ihm kommt die Marke, und mitgeprüft ist,
     * dass die Schaltfläche überhaupt dort steht.
     */
    private function removeForm(KernelBrowser $client, CostCategory $category): \Symfony\Component\DomCrawler\Form
    {
        $crawler = $client->request('GET', '/abrechnung/kostenarten');

        return $crawler->filter('form[action="/abrechnung/kostenarten/'.$category->getId().'/entfernen"]')->form();
    }

    private function category(Property $property, string $name): CostCategory
    {
        $category = new CostCategory($property, $name, CostKind::Base);
        $this->categories()->save($category);

        return $category;
    }

    private function cost(Property $property, CostCategory $category): void
    {
        $unit = $this->createUnit($property, 'Wohnung');
        $period = new BillingPeriod(
            $unit,
            'Abrechnung 2025/2026',
            new \DateTimeImmutable('2025-12-01'),
            new \DateTimeImmutable('2026-11-30'),
        );

        $this->service(BillingPeriodRepository::class)->save($period);
        $this->service(CostRepository::class)->save(new Cost($period, $category, 'Wartung', Money::of('80.00', 'EUR')));
    }

    private function categories(): CostCategoryRepository
    {
        return $this->service(CostCategoryRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('kostenart-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
