<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Die Sprache hängt am Benutzer.
 *
 * Nicht an der Adresse. Es gibt kein `/en/…`; eine Sprachkennung im Weg wäre eine
 * zweite Adresse für dieselbe Seite, und jeder weitergegebene Verweis trüge die Sprache
 * dessen mit, der ihn geschickt hat.
 *
 * Der Browser schlägt vor, er entscheidet nicht. Sein Wunsch greift nur, solange
 * niemand angemeldet ist — danach gilt, was im Profil steht.
 */
final class LocaleTest extends WebTestCase
{
    use CreatesUsers;

    public function testAnAccountSeesItsOwnLanguage(): void
    {
        $client = self::createClient();
        $client->loginUser($this->englishUser('englisch@example.org'));

        $crawler = $client->request('GET', '/profil');

        self::assertStringContainsString('Display name', $crawler->text());
        self::assertStringNotContainsString('Anzeigename', $crawler->text());
    }

    public function testTheChoiceTakesEffectWithoutSigningInAgain(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = $this->createUser('umschalter@example.org');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/profil');
        self::assertStringContainsString('Anzeigename', $crawler->text());

        $client->submit($crawler->selectButton('Speichern')->form(['profile[locale]' => 'en']));

        // Dieselbe Sitzung, keine neue Anmeldung.
        self::assertStringContainsString('Display name', $client->followRedirect()->text());
    }

    public function testTheBrowserSuggestsALanguageToSomebodyWithoutAnAccount(): void
    {
        $client = self::createClient();
        // Ohne ein einziges Konto steht auf dieser Adresse die Seite „Noch kein Konto
        // vorhanden" statt des Anmeldeformulars.
        $this->createUser('irgendwer@example.org');

        $crawler = $client->request('GET', '/anmelden', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);

        self::assertStringContainsString('Sign in', $crawler->text());
        self::assertStringNotContainsString('Anmelden', $crawler->text());
    }

    public function testALanguageWithoutACatalogueFallsBackToTheDefault(): void
    {
        $client = self::createClient();
        $this->createUser('franzose@example.org');

        // Angeboten wird nur, wofür ein Katalog vorliegt. Eine halb übersetzte Oberfläche
        // wäre ein Versprechen, das die Anwendung nicht hält.
        $crawler = $client->request('GET', '/anmelden', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        self::assertStringContainsString('Anmelden', $crawler->text());
    }

    public function testTheAccountBeatsTheBrowser(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('deutsch@example.org'));

        $crawler = $client->request('GET', '/profil', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);

        // Wer gewählt hat, hat entschieden.
        self::assertStringContainsString('Anzeigename', $crawler->text());
    }

    private function englishUser(string $email): User
    {
        $user = $this->createUser($email);
        $user->setLocale('en');
        $this->service(UserRepository::class)->save($user);

        return $user;
    }
}
