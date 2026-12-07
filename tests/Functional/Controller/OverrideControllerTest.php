<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\ControlCommandGroup;
use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\TemporaryOverride;
use App\Enum\ControlOperation;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\DeviceDiscovery;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auszeiten in der Oberfläche.
 *
 * Geprüft wird vor allem, was nicht geht: zwei sich überschneidende Urlaube, das
 * Löschen einer laufenden Absenkung, der Zugriff auf eine Auszeit eines fremden Objekts.
 */
final class OverrideControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('auszeit-betrachter@example.org'));

        $client->request('GET', '/auszeit');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAnEmptyInstallationSaysSo(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testAVacationCanBeCreated(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $room = $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');

        $crawler = $client->request('GET', '/auszeit/urlaub');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form(), [
            'vacation[name]' => 'Winterurlaub',
            'vacation[startsAt]' => $this->localInput('+10 days'),
            'vacation[endsAt]' => $this->localInput('+24 days'),
            'vacation[celsius]' => '16',
            'vacation[rooms]' => [(string) $room->getId()],
        ]);

        $overrides = $this->overrides()->findFor($property);

        self::assertCount(1, $overrides);
        self::assertSame('Winterurlaub', $overrides[0]->getName());
        self::assertSame(16.0, $overrides[0]->getCelsius());
        self::assertSame(OverrideState::Planned, $overrides[0]->getState());
        self::assertResponseRedirects('/auszeit/'.$overrides[0]->getId());
    }

    public function testOnlyDevicesThatTakeATemperatureAreOffered(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $this->createRoom($this->createUnit($property, 'Wohnung'), 'Wohnzimmer');
        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $this->service(SmartHomeConnectionRepository::class)->save($connection);
        $this->service(DeviceDiscovery::class)->adopt($connection, ['fake-1' => null, 'fake-4' => null]);

        $crawler = $client->request('GET', '/auszeit/urlaub');
        self::assertResponseIsSuccessful();

        // Eine Steckdose in der Auswahl einer Absenkung verspräche etwas, das sie nicht kann.
        self::assertCount(1, $crawler->filter('input[name="vacation[devices][]"]'));
        self::assertStringNotContainsString('Steckdose', $crawler->filter('details.choice-field')->text());

        // Ohne Gruppe gibt es nichts zu wählen, also auch keine Überschrift dazu.
        self::assertStringNotContainsString('Gruppen', $crawler->filter('form')->last()->text());

        // Jedes Kästchen steht in seiner Kachel, die Gruppe trägt ihre Überschrift.
        self::assertSame(
            $crawler->filter('main input[type="checkbox"]')->count(),
            $crawler->filter('main label.choice-chip > input[type="checkbox"]')->count(),
        );
        self::assertGreaterThan(0, $crawler->filter('fieldset.choice-field > legend')->count());
    }

    public function testAnOverlappingVacationIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $this->vacation($property, '+10 days', '+24 days');

        $crawler = $client->request('GET', '/auszeit/urlaub');
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'vacation[name]' => 'Zweiter Urlaub',
            'vacation[startsAt]' => $this->localInput('+17 days'),
            'vacation[endsAt]' => $this->localInput('+31 days'),
            'vacation[celsius]' => '15',
        ]);

        // Welcher Vorzustand am Ende gälte, wäre bei zwei Urlauben nicht mehr zu sagen.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->overrides()->findFor($property));
        self::assertStringContainsString('bereits ein Urlaub geplant', $crawler->text());
    }

    public function testAVacationEndingBeforeItStartsIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit/urlaub');
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'vacation[name]' => 'Verdreht',
            'vacation[startsAt]' => '2026-12-20T08:00',
            'vacation[endsAt]' => '2026-12-10T18:00',
            'vacation[celsius]' => '16',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->overrides()->findFor($property));
    }

    public function testAVacationThatIsAlreadyOverIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit/urlaub');
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'vacation[name]' => 'Vorbei',
            'vacation[startsAt]' => $this->localInput('-14 days'),
            'vacation[endsAt]' => $this->localInput('-7 days'),
            'vacation[celsius]' => '16',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->overrides()->findFor($property));
        self::assertStringContainsString('liegt in der Vergangenheit', $crawler->text());
    }

    public function testATemporaryChangeGetsItsEndFromTheDuration(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit/kurz');
        $client->submit($crawler->filter('form')->form(), [
            'temporary_change[name]' => 'Kurz wärmer',
            'temporary_change[bezug]' => 'relative',
            'temporary_change[betrag]' => '1',
            'temporary_change[ende]' => 'duration',
            'temporary_change[dauer]' => '90',
        ]);

        $overrides = $this->overrides()->findFor($property);

        self::assertCount(1, $overrides);
        self::assertTrue($overrides[0]->isRelative());
        self::assertSame(1.0, $overrides[0]->getDelta());
        self::assertSame(
            90 * 60,
            $overrides[0]->getEndsAt()->getTimestamp() - $overrides[0]->getStartsAt()->getTimestamp(),
        );
    }

    public function testATemporaryChangeUntilTomorrowMorningEndsAtSeven(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit/kurz');
        $client->submit($crawler->filter('form')->form(), [
            'temporary_change[name]' => 'Bis morgen',
            'temporary_change[bezug]' => 'absolute',
            'temporary_change[betrag]' => '18',
            'temporary_change[ende]' => 'tomorrow_morning',
        ]);

        $overrides = $this->overrides()->findFor($property);

        self::assertCount(1, $overrides);
        self::assertSame(
            '07:00',
            $overrides[0]->getEndsAt()->setTimezone(new \DateTimeZone($property->getTimezone()))->format('H:i'),
        );
    }

    public function testADurationWithoutMinutesIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/auszeit/kurz');
        $crawler = $client->submit($crawler->filter('form')->form(), [
            'temporary_change[name]' => 'Ohne Ende',
            'temporary_change[ende]' => 'duration',
            'temporary_change[dauer]' => '',
        ]);

        // Ein geratenes Ende wäre erfunden, ein fehlendes bliebe unbemerkt: Eine Auszeit
        // ohne Ablauf beendet niemand mehr. Deshalb weist das Formular die Eingabe ab.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->overrides()->findFor($property));
    }

    public function testAPlannedOverrideCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->vacation($property, '2026-12-20 08:00', '2027-01-03 18:00');

        $path = '/auszeit/'.$override->getId().'/entfernen';
        $crawler = $client->request('GET', '/auszeit/'.$override->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/auszeit');
        self::assertSame([], $this->overrides()->findFor($property));
    }

    public function testARunningOverrideCannotBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->running($property);

        $path = '/auszeit/'.$override->getId().'/entfernen';
        $crawler = $client->request('GET', '/auszeit/'.$override->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        // Sie zu löschen nähme den einzigen Weg zurück, auf dem der Wert verschwindet.
        self::assertResponseRedirects('/auszeit/'.$override->getId());
        self::assertCount(1, $this->overrides()->findFor($property));
    }

    public function testAnOpenNoticeCanBeAcknowledged(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->vacation($property, '2026-12-20 08:00', '2027-01-03 18:00');
        $override->note('override.notice.restore_failed');
        $this->overrides()->save($override);

        $path = '/auszeit/'.$override->getId().'/kenntnis';
        $crawler = $client->request('GET', '/auszeit/'.$override->getId());

        self::assertStringContainsString('Offener Hinweis', $crawler->text());

        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');
        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertFalse($this->overrides()->findFor($property)[0]->hasOpenNotice());
    }

    public function testARunningOverrideCanBeStoppedEarly(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->running($property);

        $path = '/auszeit/'.$override->getId().'/beenden';
        $crawler = $client->request('GET', '/auszeit/'.$override->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertResponseRedirects('/auszeit/'.$override->getId());
        // Ohne gesicherten Vorzustand wird nichts gesetzt — beendet ist sie trotzdem.
        self::assertFalse($this->overrides()->findFor($property)[0]->getState()->isDeviating());
    }

    public function testAPlannedOverrideStoppedEarlyIsJustCancelled(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->vacation($property, '2026-12-20 08:00', '2027-01-03 18:00');

        $path = '/auszeit/'.$override->getId().'/beenden';
        $crawler = $client->request('GET', '/auszeit/'.$override->getId());
        $token = $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');

        $client->request('POST', $path, ['_token' => (string) $token]);

        self::assertSame(OverrideState::Cancelled, $this->overrides()->findFor($property)[0]->getState());
    }

    public function testWithoutAPropertyThereIsNothingToPlan(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/auszeit/urlaub');
        self::assertResponseRedirects('/auszeit');

        $client->request('GET', '/auszeit/kurz');
        self::assertResponseRedirects('/auszeit');
    }

    public function testAnOverrideOfAnotherPropertyIsNotThere(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $override = $this->vacation($this->createProperty('Zweites Haus'), '2026-12-20 08:00', '2027-01-03 18:00');

        $client->request('GET', '/auszeit/'.$override->getId());

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAnActionWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $override = $this->vacation($property, '2026-12-20 08:00', '2027-01-03 18:00');

        $client->request('POST', '/auszeit/'.$override->getId().'/entfernen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertCount(1, $this->overrides()->findFor($property));
    }

    private function localInput(string $relative): string
    {
        return (new \DateTimeImmutable($relative, new \DateTimeZone('Europe/Berlin')))->format('Y-m-d\TH:i');
    }

    private function vacation(Property $property, string $from, string $until): TemporaryOverride
    {
        $zone = new \DateTimeZone($property->getTimezone());
        $override = new TemporaryOverride(
            $property,
            'Winterurlaub',
            OverrideKind::Vacation,
            new \DateTimeImmutable($from, $zone),
            new \DateTimeImmutable($until, $zone),
        );

        $override->setCelsius(16.0);
        $this->overrides()->save($override);

        return $override;
    }

    /**
     * Eine Auszeit, an der gerade ein abweichender Wert steht.
     */
    private function running(Property $property): TemporaryOverride
    {
        $override = $this->vacation($property, '2026-12-20 08:00', '2027-01-03 18:00');
        $override->started($this->group($property));
        $this->overrides()->save($override);

        return $override;
    }

    private function group(Property $property): ControlCommandGroup
    {
        $group = new ControlCommandGroup(
            $property,
            ControlOperation::SetTarget,
            'Urlaub',
            new \DateTimeImmutable('2026-12-20 08:00'),
        );

        $this->service(ControlCommandGroupRepository::class)->save($group);

        return $group;
    }

    private function overrides(): TemporaryOverrideRepository
    {
        return $this->service(TemporaryOverrideRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('auszeit-verwalter@example.org', UserRole::Admin));

        return $client;
    }
}
