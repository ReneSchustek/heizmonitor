<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\HelpTopic;
use App\Service\LegalDetails;
use App\Service\SettingService;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Hilfe in der Anwendung.
 *
 * Sie ist nur etwas wert, wenn zu jedem Thema auch ein Text steht. Ein Thema ohne
 * Übersetzung zeigte seinen Schlüssel — und das fiele erst dem Benutzer auf.
 */
final class HelpControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testSendsAnUnknownVisitorToTheLoginPage(): void
    {
        $client = self::createClient();
        $this->createUser('jemand@example.org');

        $client->request('GET', '/hilfe');

        self::assertResponseRedirects('http://localhost/anmelden');
    }

    public function testShowsEveryTopicWithTitleAndText(): void
    {
        $client = $this->signedIn();
        $crawler = $client->request('GET', '/hilfe');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());

        foreach (HelpTopic::cases() as $topic) {
            $section = $crawler->filter('#'.$topic->anchor());

            self::assertCount(1, $section, \sprintf('Zum Thema "%s" fehlt der Abschnitt.', $topic->value));
            // Ein fehlender Text zeigte den Schlüssel — der enthält immer einen Punkt.
            self::assertStringNotContainsString($topic->text(), $section->text());
            // Nur der Fließtext: Die Reiterreihe aller Themen käme allein schon über die Grenze.
            $prose = implode(' ', $section->filter('p, li')->each(static fn ($node): string => $node->text()));
            self::assertGreaterThan(120, mb_strlen($prose), \sprintf('Der Text zu "%s" ist zu kurz.', $topic->value));
        }
    }

    public function testEveryPanelCarriesTheWholeRowAndMarksItsOwnTab(): void
    {
        $crawler = $this->signedIn()->request('GET', '/hilfe');

        $count = \count(HelpTopic::cases());

        foreach (HelpTopic::cases() as $topic) {
            $panel = '#'.$topic->anchor().' ';

            // Von jedem Blatt führt ein Reiter auf jedes Thema — die Reihe ist zugleich
            // das Inhaltsverzeichnis.
            self::assertCount(
                $count,
                $crawler->filter($panel.'.tabs__tab'),
                \sprintf('Dem Blatt "%s" fehlen Reiter.', $topic->value),
            );

            // Markiert ist der Reiter nur im eigenen Blatt. Sichtbar ist immer nur eines,
            // also stimmt die Markierung ohne eine Zeile JavaScript.
            $active = $crawler->filter($panel.'.tabs__tab--active');

            self::assertCount(1, $active, \sprintf('Im Blatt "%s" ist kein Reiter markiert.', $topic->value));
            self::assertSame('#'.$topic->anchor(), $active->attr('href'));
            self::assertSame('true', $active->attr('aria-current'));
        }
    }

    public function testTheOverviewCarriesAQuestionMarkThatLeadsToItsTopic(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        $link = $crawler->filter('.page-head__help');

        self::assertCount(1, $link);
        self::assertSame('/hilfe#'.HelpTopic::Overview->anchor(), $link->attr('href'));
        // Ein Fragezeichen allein ist für eine Sprachausgabe nichts.
        self::assertStringContainsString('Hilfe', $link->filter('.visually-hidden')->text());
    }

    public function testWithoutASourceAddressItNamesThePathInsteadOfALinkIntoNothing(): void
    {
        $crawler = $this->signedIn()->request('GET', '/hilfe');

        self::assertStringContainsString('docs/handbuch.md', $crawler->text());
        self::assertCount(0, $crawler->filter('a[href*="/blob/main/docs/"]'));
    }

    public function testWithASourceAddressItLinksToTheManual(): void
    {
        $client = $this->signedIn();
        $this->service(SettingService::class)->set(LegalDetails::SOURCE_URL, 'https://example.org/heizmonitor', null);

        $crawler = $client->request('GET', '/hilfe');

        self::assertCount(1, $crawler->filter('a[href="https://example.org/heizmonitor/blob/main/docs/handbuch.md"]'));
    }

    public function testTheSidebarLeadsToTheHelp(): void
    {
        $crawler = $this->signedIn()->request('GET', '/');

        self::assertCount(1, $crawler->filter('.sidebar__aside a[href="/hilfe"]'));
    }

    private function signedIn(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('hilfe@example.org'));

        return $client;
    }
}
