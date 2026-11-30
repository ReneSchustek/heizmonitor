<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\PropertyRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Verwaltung der Objekte.
 *
 * Am wichtigsten ist der Fall mit genau einem Objekt: Wer nur eines führt, bekommt keine
 * Auswahl zu sehen. Der Einzelfall ist der Normalfall und darf nicht durch
 * Mandantenführung belastet werden.
 */
final class PropertyControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('objekt-betrachter@example.org'));

        $client->request('GET', '/objekte');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheListShowsWhatExists(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Haus am Hang');

        $crawler = $client->request('GET', '/objekte');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Haus am Hang', $crawler->text());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte');

        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testANewPropertyTakesItsDefaultsFromTheSettings(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');

        // Wer nur ein Objekt führt, soll Zeitzone und Währung nicht zweimal eintragen.
        self::assertSame('Europe/Berlin', $crawler->filter('#property_timezone option[selected]')->attr('value'));
        self::assertSame('EUR', $crawler->filter('#property_currency')->attr('value'));
    }

    public function testAPropertyCanBeCreated(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');
        $client->submit($crawler->filter('form')->form(), ['property[name]' => 'Ferienwohnung']);

        self::assertResponseRedirects('/objekte');
        self::assertCount(1, $this->service(PropertyRepository::class)->findActive());
    }

    public function testAPropertyCanBeRenamed(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Alter Name');

        $crawler = $client->request('GET', \sprintf('/objekte/%d/bearbeiten', (int) $property->getId()));
        $client->submit($crawler->filter('form')->form(), ['property[name]' => 'Neuer Name']);

        self::assertSame('Neuer Name', $this->reload((int) $property->getId())->getName());
    }

    /**
     * Eine abgewiesene Eingabe sagt es — sichtbar und am Feld.
     *
     * Die Vorgabe des Rahmenwerks reicht dafür nicht. Sie setzt die Meldung farblos
     * über das Feld, wo sie sich wie ein weiterer Hinweis liest; wer sie überliest, hält
     * seine Eingabe für angenommen. Geprüft wird deshalb die Darstellung und nicht nur,
     * dass nichts gespeichert wurde.
     */
    public function testARejectedEntrySaysSoAtTheFieldItself(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Haus am Hang');

        $crawler = $client->request('GET', \sprintf('/objekte/%d/bearbeiten', (int) $property->getId()));
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'property[latitude]' => '52.50000012345678',
        ]);

        // Keine Weiterleitung: Das Formular kommt zurück, statt gespeichert zu werden.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());

        $field = $crawler->filter('#property_latitude');
        self::assertSame('true', $field->attr('aria-invalid'));
        self::assertCount(1, $crawler->filter('.field-error[role="alert"]'));

        // Und der Browser hält dieselbe Eingabe schon vorher an, statt sie erst zum
        // Server zu schicken.
        self::assertNotNull($field->attr('pattern'));
        self::assertNotSame('', (string) $field->attr('title'));
    }

    public function testEveryFieldOfAPropertyArrives(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');
        $client->submit($crawler->filter('form')->form(), [
            'property[name]' => 'Ferienwohnung',
            'property[address]' => 'Seeweg 1',
            'property[timezone]' => 'Europe/Zurich',
            'property[currency]' => 'CHF',
        ]);

        $property = $this->service(PropertyRepository::class)->findActive()[0];

        self::assertSame('Seeweg 1', $property->getAddress());
        self::assertSame('Europe/Zurich', $property->getTimezone());
        self::assertSame('CHF', $property->getCurrency());
    }

    public function testTheRetentionIsChosenFromAListAndSaysWhatItCovers(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');

        // Feste Auswahl statt freier Dauer: Die Zahl entscheidet über das Löschen von
        // Rohdaten, und ein Tippfehler wäre dort teuer.
        self::assertCount(1, $crawler->filter('select[name="property[retention]"]'));
        self::assertStringContainsString('ausschließlich für Messwerte', $crawler->text());

        $client->submit($crawler->filter('form')->form(), [
            'property[name]' => 'Ferienwohnung',
            'property[retention]' => 'P2Y',
        ]);

        self::assertSame('P2Y', $this->service(PropertyRepository::class)->findActive()[0]->getRetention());
    }

    public function testWithoutAChoiceTheRetentionOfTheApplicationApplies(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');
        $client->submit($crawler->filter('form')->form(), ['property[name]' => 'Haus']);

        // Leer heißt nicht „unbegrenzt", sondern „es gilt die Einstellung".
        self::assertNull($this->service(PropertyRepository::class)->findActive()[0]->getRetention());
    }

    public function testACurrencyThatIsNoCodeIsRefused(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/objekte/neu');
        $client->submit($crawler->filter('form')->form(), [
            'property[name]' => 'Ferienwohnung',
            'property[currency]' => 'Euro',
        ]);

        self::assertSame(0, $this->service(PropertyRepository::class)->countActive());
    }

    public function testAPropertyCanBeDeactivated(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Aufgegeben');

        $crawler = $client->request('GET', '/objekte');
        $client->submit($crawler->filter(\sprintf('form[action="/objekte/%d/zustand"]', (int) $property->getId()))->form());

        self::assertFalse($this->reload((int) $property->getId())->isActive());
    }

    public function testAPropertyWithContentCannotBeRemoved(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Bewohnt');
        $this->createUnit($property, 'Wohnung');

        $crawler = $client->request('GET', '/objekte');

        // Es gibt gar keine Schaltfläche zum Entfernen — stattdessen steht da, was hängt.
        self::assertCount(0, $crawler->filter(\sprintf('form[action="/objekte/%d/entfernen"]', (int) $property->getId())));
        self::assertStringContainsString('1 Einheit', $crawler->text());
    }

    public function testAnEmptyPropertyCanBeRemoved(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $property = $this->createProperty('Leer');

        $crawler = $client->request('GET', '/objekte');
        $client->submit($crawler->filter(\sprintf('form[action="/objekte/%d/entfernen"]', (int) $property->getId()))->form());

        self::assertSame(0, $this->service(PropertyRepository::class)->countActive());
    }

    public function testASinglePropertyNeedsNoChoice(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Das einzige');

        $crawler = $client->request('GET', '/objekte');

        self::assertCount(0, $crawler->filter('.sidebar__property'));
    }

    public function testASecondPropertyBringsTheChoice(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Das eine');
        $this->createProperty('Das andere');

        $crawler = $client->request('GET', '/objekte');

        self::assertCount(1, $crawler->filter('.sidebar__property'));
        self::assertCount(2, $crawler->filter('.sidebar__property option'));
    }

    public function testTheChosenPropertyIsRemembered(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Das eine');
        $second = $this->createProperty('Das andere');

        $this->choose($client, (int) $second->getId());
        $crawler = $client->request('GET', '/struktur');

        self::assertStringContainsString('Das andere', $crawler->filter('.page-head')->text());
    }

    public function testAnUnknownPropertyCannotBeChosen(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->createProperty('Das eine');
        $this->createProperty('Das andere');

        $this->choose($client, 999999);

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    private function choose(KernelBrowser $client, int $id): void
    {
        $crawler = $client->request('GET', '/objekte');
        $token = (string) $crawler->filter('.sidebar__property input[name="_token"]')->attr('value');

        $client->request('POST', '/objekte/wahl', ['_token' => $token, 'property' => $id]);
    }

    private function administrator(): User
    {
        return $this->createUser('objekt-verwalter@example.org', UserRole::Admin);
    }

    private function reload(int $id): Property
    {
        $property = $this->service(PropertyRepository::class)->find($id);
        self::assertNotNull($property);

        return $property;
    }
}
