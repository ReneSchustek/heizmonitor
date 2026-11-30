<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Service\LegalDetails;
use App\Service\SettingService;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Impressum und Datenschutzerklärung.
 *
 * Beide stehen offen. Wer wissen will, wer eine Anwendung betreibt und was sie mit
 * seinen Daten tut, soll sich dafür nicht anmelden müssen.
 *
 * Ohne eingetragenen Betreiber wird keiner erfunden. Geprüft wird deshalb vor allem,
 * was die Seiten nicht zeigen.
 */
final class LegalControllerTest extends WebTestCase
{
    use CreatesUsers;

    /** Der deutsche Wortlaut wird geprüft, also wird die Sprache auch verlangt. */
    private const array GERMAN = ['HTTP_ACCEPT_LANGUAGE' => 'de'];

    public function testTheLegalNoticeIsReachableWithoutSigningIn(): void
    {
        $client = self::createClient();

        $client->request('GET', '/impressum');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testThePrivacyStatementIsReachableWithoutSigningIn(): void
    {
        $client = self::createClient();

        $client->request('GET', '/datenschutz');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAnOperatorItSaysWhatIsMissingInsteadOfInventingOne(): void
    {
        $client = self::createClient();

        // Die Sprache steht ausdrücklich da: Ohne Anmeldung schlägt der Browser eine vor,
        // und der Testclient gibt sich von Haus aus als englisch aus.
        $crawler = $client->request('GET', '/impressum', server: self::GERMAN);

        self::assertSame('Noch kein Betreiber eingetragen', $crawler->filter('.empty-state__title')->text());
    }

    public function testWithoutAnOperatorTheFooterDoesNotLinkToTheLegalNotice(): void
    {
        // Ein Verweis auf ein leeres Impressum ist schlechter als keiner.
        $client = self::createClient();

        $crawler = $client->request('GET', '/datenschutz');

        self::assertCount(0, $crawler->filter('.footer__links a[href="/impressum"]'));
        self::assertCount(1, $crawler->filter('.footer__links a[href="/datenschutz"]'));
    }

    public function testWithAnOperatorTheAddressAppearsAndTheFooterLinksToIt(): void
    {
        $client = self::createClient();
        $this->enterOperator();

        $crawler = $client->request('GET', '/impressum');

        self::assertStringContainsString('Beispielhausen', $crawler->filter('.card')->text());
        self::assertCount(1, $crawler->filter('.footer__links a[href="/impressum"]'));
    }

    public function testTheFooterNamesTheVersionAndTheLicence(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/datenschutz', server: self::GERMAN);

        self::assertStringContainsString('Fassung', $crawler->filter('.footer')->text());
        self::assertStringContainsString('MIT-Lizenz', $crawler->filter('.footer')->text());
    }

    public function testWithoutASourceAddressTheFooterDoesNotLinkToIt(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/datenschutz');

        self::assertStringNotContainsString('Quelltext', $crawler->filter('.footer')->text());
    }

    public function testTheSignInPageCarriesTheFooterAsWell(): void
    {
        $client = self::createClient();
        $this->createUser('someone@example.org');

        $crawler = $client->request('GET', '/anmelden');

        self::assertCount(1, $crawler->filter('.footer'));
    }

    public function testTheMarkIsAnImageAndNoLongerASubstituteCharacter(): void
    {
        $client = self::createClient();

        $crawler = $client->request('GET', '/datenschutz');

        self::assertCount(1, $crawler->filter('.sidebar__brand img.brand-mark'));
        self::assertNotEmpty($crawler->filter('link[rel="icon"]')->attr('href'));
    }

    private function enterOperator(): void
    {
        $settings = $this->service(SettingService::class);

        $settings->set(LegalDetails::OPERATOR, 'Erika Beispiel', null);
        $settings->set(LegalDetails::STREET, 'Beispielweg 1', null);
        $settings->set(LegalDetails::POSTAL_CODE, '12345', null);
        $settings->set(LegalDetails::CITY, 'Beispielhausen', null);
        $settings->set(LegalDetails::EMAIL, 'post@example.org', null);
    }
}
