<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\NotificationChannelKind;
use App\Enum\NotificationState;
use App\Enum\UserRole;
use App\Integration\Fake\FakeNotificationProvider;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Repository\NotificationRuleRepository;
use App\Service\NotificationChannelSecrets;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Oberfläche der Benachrichtigungen.
 *
 * Der Schlüssel steht nirgends. Weder in der Liste noch im Formular — nur, ob einer
 * hinterlegt ist. Wer ihn anzeigt, hat ihn an zwei Orten.
 *
 * Der Testversand meldet ehrlich, was nicht ging. Eine Schaltfläche, die immer „in
 * Ordnung" sagt, erzeugt Vertrauen in einen Weg, der nicht trägt.
 */
final class NotificationControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private Property $property;

    public function testTheQueueShowsWhatIsWaiting(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $this->queue($channel, 'Bad nicht erreichbar');

        $crawler = $client->request('GET', '/benachrichtigungen');

        self::assertResponseIsSuccessful();
        // Die erste Tabelle ist der Zustandsspiegel; die Liste steht darunter.
        self::assertStringContainsString('Bad nicht erreichbar', $crawler->filter('table')->last()->text());
        self::assertGreaterThan(0, $crawler->filter('svg.chart rect.chart__bar')->count());
    }

    public function testTheQueueCanBeNarrowedByState(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        // Mit Weg und Regel steht oben kein Hinweis, der Leerzustand unten gehört dann
        // eindeutig zur Warteschlange.
        $this->rule($channel);
        $this->queue($channel, 'Wartet');

        // Der Zustandsspiegel oben zählt immer vier Zeilen; gemeint ist die Liste darunter.
        self::assertSame(
            1,
            $client->request('GET', '/benachrichtigungen?zustand=pending')->filter('table')->last()->filter('tbody tr')->count(),
        );
        // Ohne Treffer steht dort kein leeres Gitter, sondern ein erklärender Leerzustand.
        $client->request('GET', '/benachrichtigungen?zustand=sent');
        self::assertSelectorTextContains('.empty-state', 'Nichts in der Warteschlange');
    }

    public function testALongQueueIsBrokenIntoPages(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $this->rule($channel);

        $size = NotificationRepository::PAGE_SIZE;

        for ($number = 1; $number <= $size + 3; ++$number) {
            $this->queue($channel, 'Nachricht '.$number);
        }

        // Eine Liste, die alles auf einmal zeigt, zeigt nichts: Wer hundert Zeilen
        // hinunterscrollt, hat oben verloren, was er suchte.
        $first = $client->request('GET', '/benachrichtigungen');
        self::assertSame($size, $first->filter('table')->last()->filter('tbody tr')->count());
        self::assertStringContainsString('Seite 1 von 2', $first->filter('.pagination')->text());

        $second = $client->request('GET', '/benachrichtigungen?seite=2');
        self::assertSame(3, $second->filter('table')->last()->filter('tbody tr')->count());
    }

    public function testTheFilterSurvivesTheJumpToTheNextPage(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $this->rule($channel);

        for ($number = 1; $number <= NotificationRepository::PAGE_SIZE + 1; ++$number) {
            $this->queue($channel, 'Nachricht '.$number);
        }

        $crawler = $client->request('GET', '/benachrichtigungen?zustand=pending');

        // Wer auf Seite eins gefiltert hat, will auf Seite zwei denselben Bestand sehen.
        self::assertStringContainsString(
            'zustand=pending',
            (string) $crawler->filter('.pagination a')->last()->attr('href'),
        );
    }

    public function testAFailedMessageCanBeSentAgain(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $notification = $this->queue($this->channel(), 'Gescheitert');
        $notification->sending();
        $notification->failed('Nicht erreichbar.', false);
        $this->notifications()->save($notification);

        $crawler = $client->request('GET', '/benachrichtigungen');
        $token = (string) $crawler->filter('form[action$="/erneut"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/benachrichtigungen/'.$notification->getId().'/erneut', ['_token' => $token]);

        self::assertResponseRedirects('/benachrichtigungen');
        self::assertSame(NotificationState::Pending, $this->onlyMessage()->getState());
    }

    public function testARunByHandReportsPartialFailuresAsSuch(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $this->queue($channel, 'Geht raus');
        // Ohne diesen Verzicht startet der Kern bei jeder Anfrage neu, und mit ihm die
        // Attrappe, der eben erst ein Weg zugewiesen wurde.
        $client->disableReboot();
        $this->fake()->reset();
        $this->fake()->handle(NotificationChannelKind::Mail->value);

        $crawler = $client->request('GET', '/benachrichtigungen');
        $token = (string) $crawler->filter('form[action$="/versenden"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/benachrichtigungen/versenden', ['_token' => $token]);
        $client->followRedirect();

        // „1 zugestellt, 0 fehlgeschlagen" — nie eine pauschale Erfolgsmeldung.
        self::assertSelectorTextContains('.notice--success', '1 zugestellt, 0 fehlgeschlagen');
    }

    public function testAChannelCanBeCreatedChangedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/benachrichtigungen/wege/neu');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', [
            'notification_channel[name]' => 'Postfach',
            'notification_channel[kind]' => NotificationChannelKind::Mail->value,
            'notification_channel[recipient]' => 'wer@example.org',
        ]);

        self::assertResponseRedirects('/benachrichtigungen/wege');
        $channels = $this->channels()->findForProperty($this->property);
        self::assertCount(1, $channels);

        $client->request('GET', '/benachrichtigungen/wege/'.$channels[0]->getId().'/bearbeiten');
        $client->submitForm('Speichern', ['notification_channel[recipient]' => 'anders@example.org']);

        self::assertSame('anders@example.org', $this->channels()->findForProperty($this->property)[0]->getRecipient());

        $client->request('POST', '/benachrichtigungen/wege/'.$channels[0]->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, '/benachrichtigungen/wege', '/entfernen'),
        ]);

        self::assertSame([], $this->channels()->findForProperty($this->property));
    }

    public function testAChannelInUseIsNotRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $this->rule($channel);

        $client->request('POST', '/benachrichtigungen/wege/'.$channel->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, '/benachrichtigungen/wege', '/entfernen'),
        ]);
        $client->followRedirect();

        self::assertSelectorTextContains('.notice--error', 'noch von einer Regel benutzt');
        self::assertCount(1, $this->channels()->findForProperty($this->property));
    }

    public function testTheSecretIsNeverShownAndSurvivesAnEdit(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $channel->setSecret('sehr-geheim');
        $this->service(NotificationChannelSecrets::class)->save($channel);

        $crawler = $client->request('GET', '/benachrichtigungen/wege/'.$channel->getId().'/bearbeiten');

        self::assertStringNotContainsString('sehr-geheim', $crawler->html());

        // Ein leeres Feld behält den hinterlegten Schlüssel, statt ihn stillschweigend zu
        // löschen.
        $client->submitForm('Speichern', ['notification_channel[recipient]' => 'anders@example.org']);

        $saved = $this->channels()->findForProperty($this->property)[0];
        self::assertTrue($saved->hasSecret());
        self::assertSame('sehr-geheim', $this->service(NotificationChannelSecrets::class)->reveal($saved));
    }

    public function testTheSecretCanBeRemovedWithoutTheChannel(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $channel->setSecret('sehr-geheim');
        $this->service(NotificationChannelSecrets::class)->save($channel);

        $crawler = $client->request('GET', '/benachrichtigungen/wege/'.$channel->getId().'/bearbeiten');
        $token = (string) $crawler->filter('form[action$="/geheimnis"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/benachrichtigungen/wege/'.$channel->getId().'/geheimnis', ['_token' => $token]);

        self::assertFalse($this->channels()->findForProperty($this->property)[0]->hasSecret());
    }

    public function testATestSendReportsTheFailureAndNotSuccess(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();
        $client->disableReboot();
        $this->fake()->reset();
        $this->fake()->handle(NotificationChannelKind::Mail->value);
        $this->fake()->failWith();

        $crawler = $client->request('GET', '/benachrichtigungen/wege');
        $token = (string) $crawler->filter('form[action$="/test"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/benachrichtigungen/wege/'.$channel->getId().'/test', ['_token' => $token]);
        $client->followRedirect();

        self::assertSelectorExists('.notice--error');
        self::assertTrue($this->channels()->findForProperty($this->property)[0]->isTroubled());
    }

    public function testARuleCanBeCreatedChangedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $channel = $this->channel();

        $client->request('GET', '/benachrichtigungen/regeln/neu');
        self::assertResponseIsSuccessful();

        $client->submitForm('Speichern', [
            'notification_rule[name]' => 'Alles Auffällige',
            'notification_rule[minimumSeverity]' => 'remarkable',
            'notification_rule[channels]' => [(string) $channel->getId()],
            'notification_rule[digestMinutes]' => '15',
            'notification_rule[cooldownMinutes]' => '720',
            'notification_rule[dailyDigestHour]' => '8',
        ]);

        self::assertResponseRedirects('/benachrichtigungen/regeln');
        $rules = $this->rules()->findForProperty($this->property);
        self::assertCount(1, $rules);
        self::assertSame(15, $rules[0]->getDigestMinutes());
        self::assertCount(1, $rules[0]->getChannels());

        $client->request('GET', '/benachrichtigungen/regeln/'.$rules[0]->getId().'/bearbeiten');
        $client->submitForm('Speichern', ['notification_rule[cooldownMinutes]' => '60']);

        self::assertSame(60, $this->rules()->findForProperty($this->property)[0]->getCooldownMinutes());

        $client->request('POST', '/benachrichtigungen/regeln/'.$rules[0]->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, '/benachrichtigungen/regeln/'.$rules[0]->getId().'/bearbeiten', '/entfernen'),
        ]);

        self::assertSame([], $this->rules()->findForProperty($this->property));
        // Der Weg bleibt: An ihm hängen andere Regeln.
        self::assertCount(1, $this->channels()->findForProperty($this->property));
    }

    public function testTheRulePageListsWhatIsSetUp(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->rule($this->channel());

        $crawler = $client->request('GET', '/benachrichtigungen/regeln');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Alles Auffällige', $crawler->filter('table')->text());
    }

    public function testARuleThatUsesAnotherChannelDoesNotBlockThisOne(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $used = $this->channel();
        $this->rule($used);

        $spare = new NotificationChannel($this->property, 'Zweitweg', NotificationChannelKind::Ntfy);
        $spare->setEndpoint('https://ntfy.example');
        $spare->setRecipient('heizung');
        $this->channels()->save($spare);

        $client->request('POST', '/benachrichtigungen/wege/'.$spare->getId().'/entfernen', [
            '_token' => $this->tokenFor($client, '/benachrichtigungen/wege', '/entfernen'),
        ]);

        // Nur der benutzte Weg bleibt stehen — der freie darf weg.
        self::assertCount(1, $this->channels()->findForProperty($this->property));
    }

    public function testAChannelWithoutANameIsNotSaved(): void
    {
        $client = $this->administratorClient();
        $this->prepare();

        $client->request('GET', '/benachrichtigungen/wege/neu');
        $client->submitForm('Speichern', [
            'notification_channel[name]' => '',
            'notification_channel[kind]' => NotificationChannelKind::Mail->value,
        ]);

        // Ein halber Weg entsteht nicht: Das Formular trägt den Fehler am Feld.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->channels()->findForProperty($this->property));
    }

    public function testAPlanningRunByHandReportsHowMuchItWrote(): void
    {
        $client = $this->administratorClient();
        $this->prepare();
        $this->rule($this->channel());

        $crawler = $client->request('GET', '/benachrichtigungen');
        $token = (string) $crawler->filter('form[action$="/planen"] input[name="_token"]')->first()->attr('value');

        $client->request('POST', '/benachrichtigungen/planen', ['_token' => $token]);
        $client->followRedirect();

        // Ohne offene Auffälligkeit entsteht nichts, und das meldet die Seite auch so.
        self::assertSelectorTextContains('.notice--success', '0 Nachrichten geplant');
    }

    public function testWithoutAPropertyThePagesExplainThemselves(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/benachrichtigungen');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/benachrichtigungen/wege');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/benachrichtigungen/regeln');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/benachrichtigungen/wege/neu');
        self::assertResponseRedirects('/benachrichtigungen/wege');

        $client->request('GET', '/benachrichtigungen/regeln/neu');
        self::assertResponseRedirects('/benachrichtigungen/regeln');

        $client->request('POST', '/benachrichtigungen/planen', ['_token' => 'egal']);
        self::assertResponseRedirects('/benachrichtigungen');
    }

    public function testAViewerReachesNoneOfThesePages(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('post-betrachter@example.org'));
        $this->prepare();

        $client->request('GET', '/benachrichtigungen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
    }

    private function channel(): NotificationChannel
    {
        $channel = new NotificationChannel($this->property, 'Postfach', NotificationChannelKind::Mail);
        $channel->setRecipient('wer@example.org');
        $this->channels()->save($channel);

        return $channel;
    }

    private function rule(NotificationChannel $channel): NotificationRule
    {
        $rule = new NotificationRule($this->property, 'Alles Auffällige');
        $rule->addChannel($channel);
        $this->rules()->save($rule);

        return $rule;
    }

    private function queue(NotificationChannel $channel, string $subject): Notification
    {
        $notification = new Notification(
            $this->property,
            $channel,
            $subject,
            'Ein Text ohne Zugangsdaten.',
            hash('sha256', $subject),
            $this->service(ClockInterface::class)->now(),
        );
        $this->notifications()->save($notification);

        return $notification;
    }

    private function onlyMessage(): Notification
    {
        $found = $this->notifications()->findForProperty($this->property, null);
        self::assertCount(1, $found);

        return $found[0];
    }

    /**
     * Die Formularmarke von der Seite, auf der die Schaltfläche steht.
     */
    private function tokenFor(KernelBrowser $client, string $page, string $suffix): string
    {
        $crawler = $client->request('GET', $page);

        return (string) $crawler->filter('form[action$="'.$suffix.'"] input[name="_token"]')->first()->attr('value');
    }

    private function fake(): FakeNotificationProvider
    {
        return $this->service(FakeNotificationProvider::class);
    }

    private function notifications(): NotificationRepository
    {
        return $this->service(NotificationRepository::class);
    }

    private function channels(): NotificationChannelRepository
    {
        return $this->service(NotificationChannelRepository::class);
    }

    private function rules(): NotificationRuleRepository
    {
        return $this->service(NotificationRuleRepository::class);
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('post-verwalter@example.org', UserRole::Admin));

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
