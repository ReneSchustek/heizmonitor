<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ein über die Konsole gesetztes Kennwort beendet, was mit dem alten begonnen hat.
 *
 * Wer ein Kennwort neu setzt, tut das oft, weil ein anderer es kennt. Eine Sitzung, die mit
 * dem alten Kennwort entstanden ist, darf das nicht überleben.
 */
final class PasswordResetSessionTest extends WebTestCase
{
    use CreatesUsers;

    private const string NEW_PASSWORD = 'ein-neues-langes-kennwort';

    public function testAnExistingSessionEndsAfterTheReset(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('sitzung@example.org'));

        $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();

        self::assertSame(Command::SUCCESS, $this->resetPassword($client, 'sitzung@example.org'));

        $client->request('GET', '/profil');
        self::assertResponseRedirects();
        self::assertStringContainsString('/anmelden', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testTheNewPasswordSignsInAndTheOldOneDoesNot(): void
    {
        $client = self::createClient();
        $this->createUser('anmeldung@example.org');
        $this->resetPassword($client, 'anmeldung@example.org');

        $this->signIn($client, 'anmeldung@example.org', self::TEST_PASSWORD);
        $client->request('GET', '/profil');
        self::assertResponseRedirects();

        $client->restart();
        $this->signIn($client, 'anmeldung@example.org', self::NEW_PASSWORD);
        $client->request('GET', '/profil');
        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    private function resetPassword(KernelBrowser $client, string $email): int
    {
        $tester = new CommandTester((new Application($client->getKernel()))->find('app:user:password'));
        $tester->setInputs([self::NEW_PASSWORD, self::NEW_PASSWORD]);

        return $tester->execute(['email' => $email]);
    }

    private function signIn(KernelBrowser $client, string $email, string $password): void
    {
        $crawler = $client->request('GET', '/anmelden');

        $client->submit($crawler->filter('form')->form(), [
            '_username' => $email,
            '_password' => $password,
        ]);
    }
}
