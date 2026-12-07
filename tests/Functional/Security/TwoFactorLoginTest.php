<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Message\SendTwoFactorAuthCode;
use App\MessageHandler\SendTwoFactorAuthCodeHandler;
use App\Repository\UserRepository;
use App\Security\TwoFactor\BackupCodeManager;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Die Anmeldung mit zweitem Faktor.
 *
 * Der erste Test ist der, um dessentwillen der ganze Aufwand betrieben wird: Das richtige
 * Kennwort allein führt nicht mehr hinein.
 *
 * Zur Weiterleitungskette: Die Anmeldung zielt zunächst wie immer auf die Übersicht.
 * Erst dort greift die Sperre und schickt zum zweiten Faktor weiter. Das ist kein Umweg,
 * sondern die Stelle, an der die Prüfung sitzt — sie fängt damit auch jeden direkten
 * Aufruf einer beliebigen anderen Seite ab.
 */
final class TwoFactorLoginTest extends WebTestCase
{
    use CreatesUsers;

    public function testTheRightPasswordAloneDoesNotLeadIn(): void
    {
        $client = self::createClient();
        $this->enableTotp($this->createUser('faktor@example.org'));

        $this->signInWithPassword($client, 'faktor@example.org');
        $client->followRedirect();

        $this->assertRedirectedToTheSecondFactor($client);
    }

    public function testNoOtherPageOpensBeforeTheSecondFactor(): void
    {
        $client = self::createClient();
        $this->enableTotp($this->createUser('gesperrt@example.org'));
        $this->signInWithPassword($client, 'gesperrt@example.org');

        // Wer die Adresse kennt, kommt trotzdem nicht an der Abfrage vorbei.
        $client->request('GET', '/profil');

        $this->assertRedirectedToTheSecondFactor($client);
    }

    public function testAValidTimeCodeLeadsIn(): void
    {
        $client = self::createClient();
        $this->enableTotp($this->createUser('zeitcode@example.org'));
        $this->signInWithPassword($client, 'zeitcode@example.org');

        $client->submit($this->challengeForm($client), ['_auth_code' => $this->totpCodeAt($this->now())]);

        self::assertResponseRedirects('/');
    }

    public function testAnExpiredTimeCodeDoesNotLeadIn(): void
    {
        $client = self::createClient();
        $this->enableTotp($this->createUser('abgelaufen@example.org'));
        $this->signInWithPassword($client, 'abgelaufen@example.org');

        $expired = $this->totpCodeAt($this->now()->modify('-4 minutes'));
        $client->submit($this->challengeForm($client), ['_auth_code' => $expired]);

        $this->assertRedirectedToTheSecondFactor($client);
    }

    public function testABackupCodeLeadsInAndIsUsedUp(): void
    {
        $client = self::createClient();
        $user = $this->createUser('ersatz@example.org');
        $this->enableTotp($user);
        $codes = $this->service(BackupCodeManager::class)->generate($user);

        $this->signInWithPassword($client, 'ersatz@example.org');
        $client->submit($this->challengeForm($client), ['_auth_code' => $codes[0]]);

        self::assertResponseRedirects('/');

        // Frisch geladen, nicht aus dem Objekt von vorhin: Der Testbrowser startet den
        // Kern je Anfrage neu, und das Konto von vor der Anmeldung kennt den Verbrauch
        // nicht.
        $reloaded = $this->service(UserRepository::class)->findOneByEmail('ersatz@example.org');
        self::assertNotNull($reloaded);
        self::assertFalse($this->service(BackupCodeManager::class)->isBackupCode($reloaded, $codes[0]));
    }

    public function testTheCodeByMailLeavesThroughTheQueue(): void
    {
        $client = self::createClient();
        $user = $this->createUser('post@example.org');
        $user->setEmailAuthEnabled(true);
        $this->service(TwoFactorPersister::class)->persist($user);

        $this->signInWithPassword($client, 'post@example.org');
        $this->challengeForm($client);

        // In der Anfrage entsteht nur ein Auftrag. Ein Mailserver, der nicht antwortet,
        // hält damit keine Anmeldung auf.
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        self::assertCount(1, $transport->getSent());
        self::assertEmailCount(0);
    }

    public function testTheQueuedCodeIsSentToTheAccount(): void
    {
        $client = self::createClient();
        $user = $this->createUser('zustellung@example.org');
        $user->setEmailAuthEnabled(true);
        $this->service(TwoFactorPersister::class)->persist($user);

        $this->signInWithPassword($client, 'zustellung@example.org');
        $this->challengeForm($client);

        $id = $user->getId();
        self::assertNotNull($id);
        ($this->service(SendTwoFactorAuthCodeHandler::class))(new SendTwoFactorAuthCode($id));

        $mail = self::getMailerMessage();

        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', 'zustellung@example.org');
    }

    public function testANewPasswordEntryDoesNotRestartTheCodeAttempts(): void
    {
        $client = self::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->enableTotp($this->createUser('raten@example.org'));

        // Alle fünf Versuche, verteilt auf zwei Kennworteingaben. Der sechste ist der richtige Code.
        $this->guessWrongCodes($client, 'raten@example.org', 3);
        $this->guessWrongCodes($client, 'raten@example.org', 2);
        $client->submit($client->request('GET', '/anmelden/zweiter-faktor')->filter('form')->form(), ['_auth_code' => $this->totpCodeAt($this->now())]);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }

    public function testTheLoginIsRecordedOnlyAfterTheSecondFactor(): void
    {
        $client = self::createClient();
        $this->enableTotp($this->createUser('vermerk@example.org'));

        $this->signInWithPassword($client, 'vermerk@example.org');

        self::assertNull($this->service(UserRepository::class)->findOneByEmail('vermerk@example.org')?->getLastLoginAt());

        $client->submit($this->challengeForm($client), ['_auth_code' => $this->totpCodeAt($this->now())]);

        self::assertNotNull($this->service(UserRepository::class)->findOneByEmail('vermerk@example.org')?->getLastLoginAt());
    }

    private function guessWrongCodes(KernelBrowser $client, string $email, int $guesses): void
    {
        // Ohne Cookie wie ein neuer Besucher: Der halb angemeldete käme nicht zum Formular.
        $client->getCookieJar()->clear();
        $this->signInWithPassword($client, $email);

        for ($guess = 0; $guess < $guesses; ++$guess) {
            $client->submit($client->request('GET', '/anmelden/zweiter-faktor')->filter('form')->form(), ['_auth_code' => 'falsch']);
        }
    }

    private function signInWithPassword(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/anmelden');

        $client->submit($crawler->filter('form')->form(), [
            '_username' => $email,
            '_password' => self::TEST_PASSWORD,
        ]);
    }

    private function challengeForm(KernelBrowser $client): Form
    {
        $client->followRedirect();

        return $client->followRedirect()->filter('form')->form();
    }

    private function assertRedirectedToTheSecondFactor(KernelBrowser $client): void
    {
        self::assertResponseRedirects();
        self::assertStringEndsWith(
            '/anmelden/zweiter-faktor',
            (string) $client->getResponse()->headers->get('Location'),
        );
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }
}
