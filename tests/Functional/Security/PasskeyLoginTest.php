<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Repository\PasskeyRepository;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\VirtualAuthenticator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Anmeldung per Passkey, vom Eintragen bis zum Hineinkommen.
 *
 * Der Ablauf wird mit einem Schlüssel aus Software durchgespielt (`VirtualAuthenticator`).
 * Anders ginge es nicht: Ein echter Passkey lebt im Browser und im Gerät, und beides gibt
 * es hier nicht.
 *
 * Die Anfragen laufen über HTTPS, weil der Standard es verlangt — ein Passkey über eine
 * unverschlüsselte Verbindung wird von der Prüfung abgewiesen, und das zu Recht.
 */
final class PasskeyLoginTest extends WebTestCase
{
    use CreatesUsers;

    private const string ORIGIN = 'https://localhost';

    private const string RELYING_PARTY_ID = 'localhost';

    public function testAPasskeyLeadsInWithoutAPassword(): void
    {
        $client = self::createClient([], ['HTTPS' => true]);
        $user = $this->createUser('passkey@example.org');
        $authenticator = new VirtualAuthenticator(self::RELYING_PARTY_ID, self::ORIGIN);

        $client->loginUser($user);
        $this->registerPasskey($client, $authenticator);

        // Neue Sitzung: Ab hier weiß die Anwendung nicht mehr, wer da kommt.
        $client->restart();
        $this->signInWithPasskey($client, $authenticator, (string) $user->getId());

        $client->request('GET', '/');
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testTheRegisteredPasskeyBelongsToTheAccount(): void
    {
        $client = self::createClient([], ['HTTPS' => true]);
        $user = $this->createUser('eigner@example.org');
        $client->loginUser($user);

        $this->registerPasskey($client, new VirtualAuthenticator(self::RELYING_PARTY_ID, self::ORIGIN));

        $owned = $this->service(PasskeyRepository::class)->findOwnedBy($this->reload('eigner@example.org'));

        self::assertCount(1, $owned);
        self::assertNotSame('', $owned[0]->getName());
    }

    public function testAnAlteredSignatureDoesNotLeadIn(): void
    {
        $client = self::createClient([], ['HTTPS' => true]);
        $user = $this->createUser('manipuliert@example.org');
        $authenticator = new VirtualAuthenticator(self::RELYING_PARTY_ID, self::ORIGIN);

        $client->loginUser($user);
        $this->registerPasskey($client, $authenticator);
        $client->restart();

        $options = $this->requestOptions($client, '/anmelden/passkey/anfrage');
        $answer = $authenticator->authenticate($options, (string) $user->getId());
        $answer['response']['signature'] = strrev((string) $answer['response']['signature']);

        $this->send($client, '/anmelden/passkey', $answer);

        self::assertNotSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testAPasskeyIsMarkedAsUsed(): void
    {
        $client = self::createClient([], ['HTTPS' => true]);
        $user = $this->createUser('verwendet@example.org');
        $authenticator = new VirtualAuthenticator(self::RELYING_PARTY_ID, self::ORIGIN);

        $client->loginUser($user);
        $this->registerPasskey($client, $authenticator);
        $client->restart();
        $this->signInWithPasskey($client, $authenticator, (string) $user->getId());

        $owned = $this->service(PasskeyRepository::class)->findOwnedBy($this->reload('verwendet@example.org'));

        self::assertNotNull($owned[0]->getLastUsedAt());
    }

    private function registerPasskey(KernelBrowser $client, VirtualAuthenticator $authenticator): void
    {
        $options = $this->requestOptions($client, '/profil/passkey/anfrage');

        $this->send($client, '/profil/passkey', $authenticator->register($options));

        self::assertTrue($client->getResponse()->isSuccessful(), $this->explain($client, 'Das Eintragen des Passkeys'));
    }

    private function signInWithPasskey(KernelBrowser $client, VirtualAuthenticator $authenticator, string $userHandle): void
    {
        $options = $this->requestOptions($client, '/anmelden/passkey/anfrage');

        $this->send($client, '/anmelden/passkey', $authenticator->authenticate($options, $userHandle));

        self::assertTrue(
            $client->getResponse()->isSuccessful() || $client->getResponse()->isRedirect(),
            $this->explain($client, 'Die Anmeldung per Passkey'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function requestOptions(KernelBrowser $client, string $path): array
    {
        $this->send($client, $path, []);

        self::assertTrue($client->getResponse()->isSuccessful(), $this->explain($client, $path));

        $decoded = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        if (!\is_array($decoded)) {
            self::fail(\sprintf('%s hat keine Bedingungen geliefert.', $path));
        }

        // Ein JSON-Objekt hat ausschließlich Zeichenkettenschlüssel; die Umschrift sagt das
        // der statischen Analyse, die es dem Aufruf allein nicht ansieht.
        $options = [];

        foreach ($decoded as $key => $value) {
            $options[(string) $key] = $value;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function send(KernelBrowser $client, string $path, array $body): void
    {
        $client->request(
            'POST',
            $path,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode($body, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Die Antwort des Bundles trägt ihre Begründung im Körper. Ohne sie stünde bei einem
     * Fehlschlag nur eine Zahl da, und die sagt bei einer misslungenen Prüfung nichts.
     */
    private function explain(KernelBrowser $client, string $what): string
    {
        return \sprintf(
            '%s wurde mit %d beantwortet: %s',
            $what,
            $client->getResponse()->getStatusCode(),
            (string) $client->getResponse()->getContent(),
        );
    }

    private function reload(string $email): User
    {
        $user = $this->service(UserRepository::class)->findOneByEmail($email);
        self::assertNotNull($user);

        return $user;
    }
}
