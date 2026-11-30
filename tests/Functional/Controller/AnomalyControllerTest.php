<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Anomaly;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\AnomalyKind;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use App\Enum\UserRole;
use App\Repository\AnomalyRepository;
use App\Repository\AnomalyRuleRepository;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Übersicht der Auffälligkeiten und ihr Regelwerk.
 *
 * Jeder Hinweis nennt Beobachtung, Zahl und Schwelle. „Auffälligkeit im Bad" zwingt zum
 * Nachsehen — und beim nächsten Mal sieht niemand mehr nach.
 *
 * Erledigt und verworfen sind zwei Dinge. Das eine heißt „es wurde etwas getan", das
 * andere „der Hinweis war für diesen Fall keiner".
 *
 * Gelöscht wird eine Auffälligkeit nicht. Was einmal auffiel, bleibt nachlesbar; die
 * Stellschrauben stehen im Regelwerk.
 */
final class AnomalyControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Property $property;

    private Room $room;

    public function testTheOverviewNamesObservationValueAndThreshold(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        $crawler = $client->request('GET', '/hinweise');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('.finding')->text();
        self::assertStringContainsString('Thermostat Bad', $text);
        self::assertStringContainsString('120', $text);
        self::assertStringContainsString('60', $text);
    }

    public function testTheOverviewShowsChartsForSeverityAndCourse(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        $crawler = $client->request('GET', '/hinweise');

        // Zahlen vor Liste: die Verteilung als Balken, der Verlauf als Linie.
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
        self::assertGreaterThan(0, $crawler->filter('svg.chart polyline.chart__line')->count());
    }

    public function testTheLeavesSeparateTheFiguresFromTheFindings(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        $crawler = $client->request('GET', '/hinweise');

        // Zwei Blätter, und jedes trägt die ganze Reihe: Sichtbar ist immer nur eines.
        self::assertCount(2, $crawler->filter('.tabs__panel'));
        self::assertCount(2, $crawler->filter('#lage .tabs__tab'));
        self::assertCount(1, $crawler->filter('#lage .tabs__tab--active'));
        self::assertCount(1, $crawler->filter('#befunde .tabs__tab--active'));

        // Der Filter lädt die Seite neu. Ohne die Sprungmarke stünde danach wieder die
        // Lage offen — und die eben gefilterte Liste wäre zugeklappt.
        self::assertStringEndsWith(
            '#befunde',
            (string) $crawler->filter('#befunde form.filter-form')->attr('action'),
        );
    }

    public function testTheFilterNarrowsBySeverity(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        $crawler = $client->request('GET', '/hinweise?grad=info');

        self::assertSame(0, $crawler->filter('.finding')->count());
        self::assertSame(1, $client->request('GET', '/hinweise?grad=critical')->filter('.finding')->count());
    }

    public function testTheFilterNarrowsByState(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(1, $client->request('GET', '/hinweise?zustand=open')->filter('.finding')->count());
        self::assertSame(0, $client->request('GET', '/hinweise?zustand=resolved')->filter('.finding')->count());
    }

    public function testAnAnomalyCanBeResolvedWithANote(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $anomaly = $this->anomaly(FindingSeverity::Critical);

        $client->request('POST', '/hinweise/'.$anomaly->getId().'/erledigt', [
            'note' => 'Batterien gewechselt.',
            '_token' => $this->tokenFor($client),
        ]);

        self::assertResponseRedirects('/hinweise');
        $found = $this->anomalies()->findFiltered($this->property, null, null, null, null)[0];
        self::assertSame(AnomalyState::Resolved, $found->getState());
        self::assertSame('Batterien gewechselt.', $found->getNote());
        self::assertNotNull($found->getHandledBy());
    }

    public function testDismissingIsNotTheSameAsResolving(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $anomaly = $this->anomaly(FindingSeverity::Critical);

        $client->request('POST', '/hinweise/'.$anomaly->getId().'/verwerfen', [
            '_token' => $this->tokenFor($client),
        ]);

        $found = $this->anomalies()->findFiltered($this->property, null, null, null, null)[0];
        self::assertSame(AnomalyState::Dismissed, $found->getState());
        self::assertNull($found->getNote());
    }

    public function testAnAnomalyCanBeAcknowledged(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $anomaly = $this->anomaly(FindingSeverity::Remarkable);

        $client->request('POST', '/hinweise/'.$anomaly->getId().'/kenntnis', [
            '_token' => $this->tokenFor($client),
        ]);

        $found = $this->anomalies()->findFiltered($this->property, null, null, null, null)[0];
        self::assertSame(AnomalyState::Acknowledged, $found->getState());
        // Zur Kenntnis genommen verlangt weiter Aufmerksamkeit.
        self::assertTrue($found->isOpen());
    }

    public function testAStateChangeWithoutTheFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $anomaly = $this->anomaly(FindingSeverity::Critical);

        $client->request('POST', '/hinweise/'.$anomaly->getId().'/erledigt', ['_token' => 'geraten']);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheDashboardShowsOnlyTheHeavyOpenOnes(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Info);

        $crawler = $client->request('GET', '/');
        self::assertSame(0, $crawler->filter('.anomaly-brief li')->count());

        $this->anomaly(FindingSeverity::Critical);
        self::assertSame(1, $client->request('GET', '/')->filter('.anomaly-brief li')->count());
    }

    public function testAResolvedAnomalyLeavesTheDashboard(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $anomaly = $this->anomaly(FindingSeverity::Critical);
        $anomaly->resolve($this->service(ClockInterface::class)->now(), null, null);
        $this->anomalies()->save($anomaly);

        self::assertSame(0, $client->request('GET', '/')->filter('.anomaly-brief li')->count());
    }

    public function testTheRulesPageShowsEveryKindWithItsDefault(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/hinweise/regeln');

        self::assertResponseIsSuccessful();
        // Jede Art mit ihrer Vorgabe: Eine Liste, die nur Ausnahmen zeigt, verschweigt, was
        // tatsächlich gilt.
        self::assertSame(\count(AnomalyKind::cases()) + 1, $crawler->filter('.card')->count());
    }

    public function testARuleCanBeCreatedChangedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/hinweise/regeln/neu');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', [
            'anomaly_rule[kind]' => AnomalyKind::NightHeating->value,
            'anomaly_rule[room]' => (string) $this->room->getId(),
            'anomaly_rule[threshold]' => '120',
        ]);

        self::assertResponseRedirects('/hinweise/regeln');
        $rules = $this->rules()->findForProperty($this->property);
        self::assertCount(1, $rules);
        self::assertSame(120.0, $rules[0]->getThreshold());

        $client->request('GET', '/hinweise/regeln/'.$rules[0]->getId().'/bearbeiten');
        $client->submitForm('Speichern', ['anomaly_rule[threshold]' => '90']);

        self::assertSame(90.0, $this->rules()->findForProperty($this->property)[0]->getThreshold());

        $client->request('POST', '/hinweise/regeln/'.$rules[0]->getId().'/entfernen', [
            '_token' => $this->ruleTokenFor($client, (int) $rules[0]->getId()),
        ]);

        self::assertResponseRedirects('/hinweise/regeln');
        self::assertSame([], $this->rules()->findForProperty($this->property));
    }

    public function testAViewerReachesNoneOfThesePages(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('hinweise-betrachter@example.org'));
        $this->prepare();

        $client->request('GET', '/hinweise');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheFilterNarrowsByRoom(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);
        $other = $this->createRoom($this->room->getUnit(), 'Küche');

        self::assertSame(
            1,
            $client->request('GET', '/hinweise?raum='.$this->room->getId())->filter('.finding')->count(),
        );
        self::assertSame(0, $client->request('GET', '/hinweise?raum='.$other->getId())->filter('.finding')->count());
    }

    public function testTheHeaviestFindingStandsFirst(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->anomaly(FindingSeverity::Info);
        $this->anomaly(FindingSeverity::Critical);

        $crawler = $client->request('GET', '/hinweise');

        // Nach Datum sortiert stünde ein Hinweis von heute Morgen über einer seit Tagen
        // laufenden Störung.
        self::assertSame(2, $crawler->filter('.finding')->count());
        self::assertStringContainsString(
            'widersprüchlich',
            $crawler->filter('.finding')->first()->filter('.badge')->first()->text(),
        );
    }

    public function testARunCanBeStartedByHand(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $crawler = $client->request('GET', '/hinweise');
        $token = (string) $crawler->filter('form[action$="/lauf"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/hinweise/lauf', ['_token' => $token]);

        self::assertResponseRedirects('/hinweise');
        // Ohne Gerät und ohne Messreihe fällt nichts auf — gemeldet wird trotzdem, was der
        // Lauf getan hat.
        $client->followRedirect();
        self::assertSelectorTextContains('.notice--success', 'Prüflauf abgeschlossen');
    }

    public function testWithoutAPropertyThePagesExplainThemselves(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/hinweise');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/hinweise/regeln');
        self::assertResponseIsSuccessful();

        // Ohne Objekt gibt es auch keine Regel anzulegen und nichts zu prüfen.
        $client->request('GET', '/hinweise/regeln/neu');
        self::assertResponseRedirects('/hinweise/regeln');

        $client->request('POST', '/hinweise/lauf', ['_token' => 'egal']);
        self::assertResponseRedirects('/hinweise');
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Bad');
    }

    private function anomaly(FindingSeverity $severity): Anomaly
    {
        $now = $this->service(ClockInterface::class)->now();
        $anomaly = new Anomaly(
            $this->property,
            AnomalyKind::DeviceUnreachable,
            $severity,
            $now->modify('-2 hours'),
            [
                '%device%' => 'Thermostat Bad',
                '%minutes%' => '120',
                '%threshold%' => '60',
            ],
        );
        $anomaly->setRoom($this->room);
        $this->anomalies()->save($anomaly);

        return $anomaly;
    }

    /**
     * Die Formularmarke von der Seite, auf der die Schaltflächen stehen.
     */
    private function tokenFor(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/hinweise');

        return (string) $crawler->filter('.finding__actions input[name="_token"]')->first()->attr('value');
    }

    private function ruleTokenFor(KernelBrowser $client, int $id): string
    {
        $crawler = $client->request('GET', '/hinweise/regeln/'.$id.'/bearbeiten');

        return (string) $crawler->filter('form[action$="/entfernen"] input[name="_token"]')->first()->attr('value');
    }

    private function anomalies(): AnomalyRepository
    {
        return $this->service(AnomalyRepository::class);
    }

    private function rules(): AnomalyRuleRepository
    {
        return $this->service(AnomalyRuleRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('hinweise-verwalter@example.org', UserRole::Admin));

        return $client;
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
