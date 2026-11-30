<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Eine Sperre gilt sofort und nicht erst bei der nächsten Anmeldung.
 *
 * Wer ein Konto sperrt, tut das oft, weil jemand gerade angemeldet ist, der es nicht mehr
 * sein soll.
 */
final class DisabledAccountSessionTest extends WebTestCase
{
    use CreatesUsers;

    public function testAnExistingSessionEndsWhenTheAccountIsDisabled(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('gesperrt-sitzung@example.org'));

        $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();

        $tester = new CommandTester((new Application($client->getKernel()))->find('app:user:disable'));
        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'gesperrt-sitzung@example.org']));

        $client->request('GET', '/profil');
        self::assertResponseRedirects();
        self::assertStringContainsString('/anmelden', (string) $client->getResponse()->headers->get('Location'));
    }
}
