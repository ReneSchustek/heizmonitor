<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Die Sitzung selbst — der Teil, der still ausfällt, wenn er falsch eingestellt ist.
 *
 * Warum hier die Einstellung geprüft wird und nicht das Cookie: `cookie_secure: auto`
 * wertet nur die native Sitzungsablage aus; sie bekommt vom Framework-Bundle den Auftrag,
 * das Schema der Anfrage heranzuziehen. Die Testumgebung benutzt eine Attrappe
 * (`session.storage.factory.mock_file`), die diesen Auftrag nicht kennt — dort fiele das
 * Cookie immer ohne `secure` aus, unabhängig von der Konfiguration. Ein Test darauf würde
 * nicht die Anwendung prüfen, sondern die Attrappe.
 *
 * Geprüft wird deshalb, dass die Einstellung dasteht. Dass sie wirkt, zeigt erst der Betrieb:
 * über HTTPS trägt das Cookie `secure; httponly; samesite=lax`, über HTTP dieselbe Zeile
 * ohne `secure`.
 */
final class SessionCookieTest extends WebTestCase
{
    use CreatesUsers;

    public function testTheSessionCookieIsConfiguredDefensively(): void
    {
        self::createClient();

        $options = static::getContainer()->getParameter('session.storage.options');

        // `auto` heißt: verschlüsselt übertragen genau dann, wenn die Anfrage es war.
        self::assertSame('auto', $options['cookie_secure']);
        self::assertSame('lax', $options['cookie_samesite']);
        self::assertTrue($options['cookie_httponly']);
    }

    public function testGivesANewSessionIdentifierAfterSigningIn(): void
    {
        // Sonst könnte jemand eine Kennung vorgeben und sie nach der Anmeldung des Opfers
        // weiterverwenden.
        $client = self::createClient();
        $this->createUser('rotation@example.org');

        $crawler = $client->request('GET', '/anmelden');
        $before = $client->getCookieJar()->get('MOCKSESSID')?->getValue();

        $client->submit($crawler->filter('form')->form(), [
            '_username' => 'rotation@example.org',
            '_password' => self::TEST_PASSWORD,
        ]);

        $after = $client->getCookieJar()->get('MOCKSESSID')?->getValue();

        self::assertNotNull($before);
        self::assertNotNull($after);
        self::assertNotSame($before, $after);
    }
}
