<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\TwoFactor\BackupCodeManager;
use App\Tests\Support\CreatesUsers;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Verwaltung des zweiten Faktors im Profil.
 *
 * Jedes Verfahren hat sein eigenes Blatt. Ersatzcodes gibt es nur, solange ein zweiter
 * Faktor besteht, denn ohne ihn wären sie ein Anmeldeweg neben dem Kennwort.
 */
final class TwoFactorControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testTheOverviewIsClosedToVisitors(): void
    {
        $client = self::createClient();
        $this->createUser('irgendwer@example.org');

        $client->request('GET', '/profil/zweiter-faktor');

        self::assertResponseRedirects('http://localhost/anmelden');
    }

    public function testTheSetupOffersAQrCodeAndTheSecretInWriting(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('einrichten@example.org'));

        $crawler = $client->request('GET', '/profil/zweiter-faktor/einrichten');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        // Der Code wird im Haus gezeichnet und steckt in der Seite — kein Verweis auf
        // einen fremden Dienst, der das Geheimnis mitlesen könnte.
        self::assertStringStartsWith('data:image/svg+xml', (string) $crawler->filter('img.qr-code')->attr('src'));
        // Daneben steht das Geheimnis zum Abtippen — in der Schreibweise, die eine
        // Authenticator-App erwartet.
        self::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $this->secretFrom($crawler));
    }

    public function testAWrongCodeDoesNotSwitchTheTimeCodeOn(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('falsch@example.org'));

        $crawler = $client->request('GET', '/profil/zweiter-faktor/einrichten');
        $client->submit($crawler->filter('form')->form(), ['two_factor_setup[code]' => '000000']);

        self::assertFalse($this->reload('falsch@example.org')->isTotpAuthenticationEnabled());
    }

    public function testTheRightCodeSwitchesTheTimeCodeOnAndHandsOutBackupCodes(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('richtig@example.org'));

        $crawler = $client->request('GET', '/profil/zweiter-faktor/einrichten');
        $client->submit($crawler->filter('form')->form(), [
            'two_factor_setup[code]' => $this->codeFor($this->secretFrom($crawler)),
        ]);

        self::assertResponseRedirects('/profil/zweiter-faktor');
        self::assertTrue($this->reload('richtig@example.org')->isTotpAuthenticationEnabled());
        self::assertCount(BackupCodeManager::CODE_COUNT, $client->followRedirect()->filter('.code-list li'));
    }

    public function testTheBackupCodesAreShownOnlyOnce(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('einmalig@example.org'));

        $crawler = $client->request('GET', '/profil/zweiter-faktor/einrichten');
        $client->submit($crawler->filter('form')->form(), [
            'two_factor_setup[code]' => $this->codeFor($this->secretFrom($crawler)),
        ]);
        $client->followRedirect();

        $again = $client->request('GET', '/profil/zweiter-faktor');

        self::assertCount(0, $again->filter('.code-list li'));
    }

    public function testSwitchingOffNeedsTheFormToken(): void
    {
        $client = self::createClient();
        $user = $this->createUser('ohnemarke@example.org');
        $this->enableTotp($user);
        $client->loginUser($user);

        $client->request('POST', '/profil/zweiter-faktor/abschalten', ['_token' => 'erfunden']);

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
        self::assertTrue($this->reload('ohnemarke@example.org')->isTotpAuthenticationEnabled());
    }

    public function testEveryMethodHasItsOwnLeaf(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('reiter@example.org'));

        $crawler = $client->request('GET', '/profil/zweiter-faktor');

        // Zeitcode, Ersatzcodes, Passkeys, E-Mail — vier Verfahren, vier Blätter.
        self::assertCount(4, $crawler->filter('.tabs__panel'));
        self::assertCount(4, $crawler->filter('#zeitcode .tabs__tab'));
        self::assertCount(1, $crawler->filter('#passkeys .tabs__tab--active'));
    }

    public function testSwitchingOffAlsoRemovesTheBackupCodes(): void
    {
        $client = self::createClient();
        $user = $this->createUser('abschalten@example.org');
        $this->enableTotp($user);
        $this->service(BackupCodeManager::class)->generate($user);
        $client->loginUser($user);

        $this->submitSmallForm($client, '/profil/zweiter-faktor/abschalten', '#zeitcode');

        $reloaded = $this->reload('abschalten@example.org');
        self::assertFalse($reloaded->isTotpAuthenticationEnabled());
        // Ersatzcodes ohne zweiten Faktor wären ein Anmeldeweg neben dem Kennwort.
        self::assertSame(0, $reloaded->countBackupCodes());
    }

    public function testSwitchingOffWithTheWrongPasswordChangesNothing(): void
    {
        $client = self::createClient();
        $user = $this->createUser('fremdsitzung@example.org');
        $this->enableTotp($user);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil/zweiter-faktor');
        $client->submit($crawler->filter('form[action="/profil/zweiter-faktor/abschalten"]')->form(), ['password' => 'geraten']);

        self::assertTrue($this->reload('fremdsitzung@example.org')->isTotpAuthenticationEnabled());
        self::assertStringContainsString('Das Kennwort stimmt nicht', $client->followRedirect()->text());
    }

    public function testTheRightPasswordNoLongerHelpsAfterTooManyAttempts(): void
    {
        $client = self::createClient();
        $user = $this->createUser('durchprobiert@example.org');
        $this->enableTotp($user);
        $client->loginUser($user);
        $form = $client->request('GET', '/profil/zweiter-faktor')
            ->filter('form[action="/profil/zweiter-faktor/abschalten"]')->form();

        foreach (['eins', 'zwei', 'drei', 'vier', 'fünf', self::TEST_PASSWORD] as $password) {
            $client->submit($form, ['password' => $password]);
        }

        self::assertTrue($this->reload('durchprobiert@example.org')->isTotpAuthenticationEnabled());
    }

    public function testTheMailFallbackCanBeSwitchedOn(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('mailweg@example.org'));

        $this->submitSmallForm($client, '/profil/zweiter-faktor/e-mail', '#nachricht');

        self::assertTrue($this->reload('mailweg@example.org')->isEmailAuthEnabled());
    }

    public function testTheMailFallbackCanBeSwitchedOffAgain(): void
    {
        $client = self::createClient();
        $user = $this->createUser('abwahl@example.org');
        $user->setEmailAuthEnabled(true);
        $this->service(UserRepository::class)->save($user);
        $client->loginUser($user);

        $this->submitSmallForm($client, '/profil/zweiter-faktor/e-mail', '#nachricht');

        self::assertFalse($this->reload('abwahl@example.org')->isEmailAuthEnabled());
    }

    public function testBackupCodesNeedASecondFactorToExist(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('vorrat@example.org'));

        $this->submitSmallForm($client, '/profil/zweiter-faktor/ersatzcodes', '#ersatzcodes');

        self::assertSame(0, $this->reload('vorrat@example.org')->countBackupCodes());
        self::assertCount(0, $client->followRedirect()->filter('.code-list li'));
    }

    public function testFreshBackupCodesReplaceTheOldOnes(): void
    {
        $client = self::createClient();
        $user = $this->createUser('erneuern@example.org');
        $this->enableTotp($user);
        $client->loginUser($user);

        $this->submitSmallForm($client, '/profil/zweiter-faktor/ersatzcodes');

        self::assertSame(BackupCodeManager::CODE_COUNT, $this->reload('erneuern@example.org')->countBackupCodes());
        self::assertCount(BackupCodeManager::CODE_COUNT, $client->followRedirect()->filter('.code-list li'));
    }

    /**
     * Schickt eines der kleinen Formulare der Übersicht ab. Die Marke kommt aus der Seite,
     * nicht aus dem Test.
     */
    private function submitSmallForm(KernelBrowser $client, string $action, string $tab = ''): void
    {
        $crawler = $client->request('GET', '/profil/zweiter-faktor');
        $form = $crawler->filter('form[action="'.$action.'"]')->form();

        $client->submit($form, $form->has('password') ? ['password' => self::TEST_PASSWORD] : []);

        // Zurück auf den Reiter, von dem die Handlung ausging — sonst stünde danach
        // wieder der erste offen.
        self::assertResponseRedirects('/profil/zweiter-faktor'.$tab);
    }

    /**
     * @return non-empty-string
     */
    private function secretFrom(Crawler $crawler): string
    {
        $secret = trim($crawler->filter('code')->text());

        if ('' === $secret) {
            self::fail('Die Einrichtung nennt kein Geheimnis zum Abtippen.');
        }

        return $secret;
    }

    /**
     * @param non-empty-string $secret
     */
    private function codeFor(string $secret): string
    {
        $now = $this->service(ClockInterface::class)->now()->getTimestamp();

        // Periode, Verfahren und Stellenzahl müssen zur Einstellung am Benutzer passen
        // (30 Sekunden, SHA-1, 6 Stellen), sonst nimmt die Anwendung den Code nicht an.
        return TOTP::create($secret, 30, 'sha1', 6)->at(max(0, $now));
    }

    private function reload(string $email): User
    {
        $user = $this->service(UserRepository::class)->findOneByEmail($email);
        self::assertNotNull($user);

        return $user;
    }
}
