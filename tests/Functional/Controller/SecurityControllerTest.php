<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anmelden und Abmelden über die Oberfläche.
 *
 * Solange kein Konto existiert, nennt die Seite den Konsolenbefehl und bietet kein Formular
 * an, das ein Konto anlegt. Fehlgeschlagene Anmeldungen verraten nicht, ob eine Adresse
 * bekannt ist, und werden nach fünf Versuchen begrenzt.
 */
final class SecurityControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testNamesTheConsoleCommandWhileNoAccountExists(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/anmelden');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('app:user:create', $crawler->filter('code')->text());

        // Kein offener Einrichtungsassistent: Es gibt kein Formular, das ein Konto anlegt.
        self::assertCount(0, $crawler->filter('form'));
    }

    public function testShowsTheLoginFormOnceAnAccountExists(): void
    {
        $client = self::createClient();
        $this->createUser('someone@example.org');

        $crawler = $client->request('GET', '/anmelden');

        self::assertCount(1, $crawler->filter('form input[name="_username"]'));
        self::assertCount(1, $crawler->filter('form input[name="_password"]'));
        // Ohne JavaScript bedienbar: Die Marke steht im Formular, nicht in einem Cookie,
        // das erst ein Skript einträgt.
        self::assertCount(1, $crawler->filter('form input[name="_csrf_token"]'));

        // Erst das Skript zeigt den Knopf: Ohne JavaScript bliebe er sonst stehen und täte nichts.
        $toggle = $crawler->filter('button.input-icon__toggle');
        self::assertNotNull($toggle->attr('hidden'));
        self::assertSame('false', $toggle->attr('aria-pressed'));
        self::assertCount(1, $crawler->filter('[data-controller="passkey"]'));
        self::assertCount(1, $crawler->filter('.auth__brand'));
    }

    public function testSendsAnAlreadySignedInVisitorOnwards(): void
    {
        // Wer angemeldet ist und die Anmeldeseite aufruft, hat sich verlaufen.
        $client = self::createClient();
        $client->loginUser($this->createUser('again@example.org'));

        $client->request('GET', '/anmelden');

        self::assertResponseRedirects('/');
    }

    public function testLetsAKnownAccountIn(): void
    {
        $client = self::createClient();
        $this->createUser('valid@example.org');

        $client->submit($this->loginForm($client), [
            '_username' => 'valid@example.org',
            '_password' => self::TEST_PASSWORD,
        ]);

        self::assertResponseRedirects('/');

        $client->followRedirect();
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testRecordsWhenAnAccountLastSignedIn(): void
    {
        $client = self::createClient();
        $user = $this->createUser('timestamp@example.org');

        self::assertNull($user->getLastLoginAt());

        $client->submit($this->loginForm($client), [
            '_username' => 'timestamp@example.org',
            '_password' => self::TEST_PASSWORD,
        ]);

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('timestamp@example.org');

        self::assertNotNull($reloaded);
        self::assertNotNull($reloaded->getLastLoginAt());
    }

    public function testAWrongPasswordAndAnUnknownAddressLookTheSame(): void
    {
        // Wer Adressen durchprobiert, darf am Unterschied der Antwort nicht ablesen können,
        // welche es gibt.
        $client = self::createClient();
        $this->createUser('existing@example.org');

        $wrongPassword = $this->failedLogin($client, 'existing@example.org', 'falsches-kennwort');
        $unknownAddress = $this->failedLogin($client, 'unknown@example.org', 'falsches-kennwort');

        self::assertSame($wrongPassword, $unknownAddress);
        self::assertNotSame('', $wrongPassword);
    }

    public function testRefusesADisabledAccountEvenWithTheRightPassword(): void
    {
        $client = self::createClient();
        $this->createUser('disabled@example.org', UserRole::Viewer, active: false);

        $client->submit($this->loginForm($client), [
            '_username' => 'disabled@example.org',
            '_password' => self::TEST_PASSWORD,
        ], serverParameters: ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        $crawler = $client->followRedirect();

        // Der deutsche Wortlaut wird geprüft, also wird die Sprache auch verlangt: Ohne
        // Anmeldung schlägt der Browser eine vor, und der Testclient gibt sich als
        // englisch aus.
        self::assertStringContainsString('gesperrt', $crawler->filter('.notice--error')->text());
    }

    public function testAnswersWithTooManyRequestsAfterRepeatedFailures(): void
    {
        $client = self::createClient();
        $this->forgetEarlierAttempts();
        $this->createUser('brute@example.org');

        // Fünf Versuche sind erlaubt, der sechste nicht mehr.
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->failedLogin($client, 'brute@example.org', 'falsch');
        }

        $client->submit($this->loginForm($client), [
            '_username' => 'brute@example.org',
            '_password' => 'falsch',
        ]);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $client->getResponse()->getStatusCode());
    }

    public function testSignsOutAgain(): void
    {
        $client = self::createClient();
        $this->createUser('signout@example.org');

        $client->submit($this->loginForm($client), [
            '_username' => 'signout@example.org',
            '_password' => self::TEST_PASSWORD,
        ]);
        $client->followRedirect();

        $client->request('GET', '/abmelden');
        self::assertResponseRedirects('/anmelden');

        $client->request('GET', '/');
        self::assertResponseRedirects('http://localhost/anmelden');
    }

    /**
     * Gibt die Fehlermeldung zurück, die nach einem gescheiterten Versuch auf der Seite
     * steht.
     */
    private function failedLogin(KernelBrowser $client, string $email, string $password): string
    {
        $client->submit($this->loginForm($client), ['_username' => $email, '_password' => $password]);

        return trim($client->followRedirect()->filter('.notice--error')->text());
    }

    private function loginForm(KernelBrowser $client): \Symfony\Component\DomCrawler\Form
    {
        return $client->request('GET', '/anmelden')->filter('form')->form();
    }

    /**
     * Die Zähler der Begrenzung liegen im Dateisystem und überleben einen Testlauf. Ohne
     * dieses Zurücksetzen hinge das Ergebnis davon ab, was vorher lief.
     */
    private function forgetEarlierAttempts(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
}
