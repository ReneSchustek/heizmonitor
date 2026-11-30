<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Webhook;
use App\Enum\UserRole;
use App\Enum\WebhookDeliveryState;
use App\Enum\WebhookEvent;
use App\Repository\PropertyRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use App\Service\SettingService;
use App\Service\WebhookSecrets;
use App\Service\WebhookSender;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Verwaltung der Ereignisziele.
 *
 * Das Geheimnisfeld ist immer leer, und ein leeres Feld löscht nichts. Sonst löschte
 * jedes Speichern der übrigen Angaben die Signatur, und die Aufrufe kämen beim Empfänger als
 * ungeprüft an — ohne dass es jemandem auffiele.
 *
 * Was nicht ankam, bleibt sichtbar. Ein Aufruf, der ins Leere lief, meldet sich nicht von
 * selbst.
 */
final class WebhookControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('ziel-betrachter@example.org'));

        $client->request('GET', '/schnittstelle/ziele');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysSoInsteadOfFailing(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/schnittstelle/ziele');

        self::assertResponseIsSuccessful();
    }

    public function testATargetCanBeCreated(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        // Unmittelbar geschickt: Ein Satz gleichnamiger Ankreuzfelder lässt sich über das
        // Formular der Prüfstrecke nur am ersten Eintrag ansprechen.
        $this->send($client, '/schnittstelle/ziele/neu', [
            'name' => 'Hausautomation',
            'target' => 'https://example.org/ereignis',
            'events' => [WebhookEvent::AnomalyDetected->value],
            'active' => '1',
        ]);

        self::assertResponseRedirects('/schnittstelle/ziele');
        $webhook = $this->webhooks()[0];
        self::assertSame('Hausautomation', $webhook->getName());
        self::assertSame([WebhookEvent::AnomalyDetected], $webhook->getEvents());
        self::assertFalse($webhook->hasSecret());
    }

    public function testATargetWithoutAnEventIsRefused(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $this->send($client, '/schnittstelle/ziele/neu', [
            'name' => 'Ohne Ereignis',
            'target' => 'https://example.org/ereignis',
            'active' => '1',
        ]);

        // Symfony antwortet auf ein abgewiesenes Formular mit 422 und zeigt es erneut.
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->webhooks());
    }

    public function testAnEmptySecretFieldKeepsTheStoredSecret(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();
        $this->service(WebhookSecrets::class)->save($webhook, 'geheim');

        $client->request('GET', '/schnittstelle/ziele/'.$webhook->getId().'/bearbeiten');
        $client->submitForm('Speichern', ['webhook[name]' => 'Neuer Name']);

        $stored = $this->webhooks()[0];
        self::assertSame('Neuer Name', $stored->getName());
        self::assertTrue($stored->hasSecret());
    }

    public function testTheSecretCanBeRemovedOnPurpose(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();
        $this->service(WebhookSecrets::class)->save($webhook, 'geheim');

        $client->request('GET', '/schnittstelle/ziele/'.$webhook->getId().'/bearbeiten');
        $client->submitForm('Geheimnis entfernen');

        self::assertFalse($this->webhooks()[0]->hasSecret());
    }

    public function testTheSecretNeverAppearsOnThePage(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();
        $this->service(WebhookSecrets::class)->save($webhook, 'streng-geheim');

        $crawler = $client->request('GET', '/schnittstelle/ziele/'.$webhook->getId().'/bearbeiten');

        self::assertStringNotContainsString('streng-geheim', $crawler->html());
    }

    public function testATestCallIsRecordedEvenWhenItFails(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();

        $client->request('GET', '/schnittstelle/ziele');
        $client->submitForm('Probe senden');

        self::assertResponseRedirects('/schnittstelle/ziele/'.$webhook->getId().'/zustellungen');
        // Die Adresse gibt es nicht; die Zustellung steht trotzdem mit ihrem Grund da.
        self::assertCount(1, $this->service(WebhookDeliveryRepository::class)->findForWebhook($this->webhooks()[0]));
    }

    public function testTheDeliveryListShowsWhatHappened(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();

        $crawler = $client->request('GET', '/schnittstelle/ziele/'.$webhook->getId().'/zustellungen');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testATargetCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $this->target();

        $client->request('GET', '/schnittstelle/ziele');
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/schnittstelle/ziele');
        self::assertSame([], $this->webhooks());
    }

    public function testAForeignTargetIsNotReachable(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');
        $foreign = $this->createProperty('Zweites Haus');
        $webhook = new Webhook($foreign, 'Fremd', 'https://example.org/fremd', $this->now());
        $webhook->setEvents([WebhookEvent::AnomalyDetected]);
        $this->service(WebhookRepository::class)->save($webhook);

        $client->request('GET', '/schnittstelle/ziele/'.$webhook->getId().'/bearbeiten');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyNothingCanBeCreated(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/schnittstelle/ziele/neu');

        self::assertResponseRedirects('/schnittstelle/ziele');
    }

    public function testATargetCanBeDeactivated(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();

        $this->send($client, '/schnittstelle/ziele/'.$webhook->getId().'/bearbeiten', [
            'name' => 'Hausautomation',
            'target' => 'https://example.org/ereignis',
            'events' => [WebhookEvent::AnomalyDetected->value],
        ]);

        // Ohne das Häkchen ist es abgeschaltet — und bekommt nichts mehr.
        self::assertFalse($this->webhooks()[0]->isActive());
    }

    public function testAFailedDeliveryIsListedWithItsReasonAndCanBeQueuedAgain(): void
    {
        $client = $this->administratorClient();
        $webhook = $this->target();
        $this->settings()->set(WebhookSender::ATTEMPTS, '1', null);

        $client->request('GET', '/schnittstelle/ziele');
        $client->submitForm('Probe senden');
        $crawler = $client->followRedirect();

        $delivery = $this->service(WebhookDeliveryRepository::class)->findForWebhook($this->webhooks()[0])[0];
        self::assertSame(WebhookDeliveryState::Failed, $delivery->getState());
        self::assertStringContainsString('gescheitert', $crawler->text());

        $client->submitForm('Erneut versuchen');
        $client->followRedirect();

        $again = $this->service(WebhookDeliveryRepository::class)->findForWebhook($this->webhooks()[0])[0];
        self::assertSame(WebhookDeliveryState::Pending, $again->getState());
    }

    /**
     * Schickt ein Formular unmittelbar — mit der Marke aus der gerenderten Seite.
     *
     * @param array<string, mixed> $fields
     */
    private function send(KernelBrowser $client, string $path, array $fields): void
    {
        $crawler = $client->request('GET', $path);
        $fields['_token'] = (string) $crawler->filter('input[name="webhook[_token]"]')->attr('value');

        $client->request('POST', $path, ['webhook' => $fields]);
    }

    private function target(): Webhook
    {
        $property = $this->createProperty('Haus');
        // Auf Port 9 lauscht üblicherweise niemand: Der Aufruf scheitert schnell und ohne Netz.
        $webhook = new Webhook($property, 'Hausautomation', 'https://127.0.0.1:9/ereignis', $this->now());
        $webhook->setEvents([WebhookEvent::AnomalyDetected]);
        $this->service(WebhookRepository::class)->save($webhook);

        return $webhook;
    }

    /**
     * @return list<Webhook>
     */
    private function webhooks(): array
    {
        $properties = $this->service(PropertyRepository::class)->findBy([], ['id' => 'ASC']);
        $found = [];

        foreach ($properties as $property) {
            $found = [...$found, ...$this->service(WebhookRepository::class)->findForProperty($property)];
        }

        return $found;
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser($this->createUser('ziel-verwalter@example.org', UserRole::Admin));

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
