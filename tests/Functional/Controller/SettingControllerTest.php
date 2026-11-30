<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use App\Enum\UserRole;
use App\Service\SettingCatalog;
use App\Service\SettingService;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Oberfläche der Einstellungen.
 *
 * Eine Gruppe, eine Seite. Die Übersicht führt hin, geändert wird in der Gruppe. Ein
 * Formular über alle achtundsechzig Einstellungen wäre eine Wand — und ein abgeschaltetes
 * Kontrollkästchen einer ungeöffneten Gruppe setzte deren Wert stillschweigend zurück.
 */
final class SettingControllerTest extends WebTestCase
{
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('betrachter@example.org'));

        $client->request('GET', '/einstellungen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testTheOverviewShowsOneTilePerGroupAndNoFields(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen');

        $catalog = $this->service(SettingCatalog::class);

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        // Gezählt wird gegen das Verzeichnis: Eine feste Zahl müsste bei jeder neuen
        // Gruppe nachgezogen werden und sagte danach weniger, als sie vorgibt.
        self::assertCount(\count($catalog->groups()), $crawler->filter('.tiles .tile'));
        // Die Übersicht ist eine Übersicht: Wer hier ein Eingabefeld sieht, scrollt wieder.
        self::assertCount(0, $crawler->filter('.setting'));
    }

    /**
     * Die Übersicht ist nach Abschnitten geordnet.
     *
     * Siebzehn Kacheln nebeneinander sind eine Wand. Geprüft wird, dass jede Gruppe
     * unter genau einer Überschrift auftaucht — eine Gruppe, die in keinem Abschnitt steht,
     * gäbe es zwar, aber niemand käme hin.
     */
    public function testEveryGroupStandsUnderExactlyOneHeading(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen');

        $catalog = $this->service(SettingCatalog::class);
        $sections = $catalog->sections();

        $placed = [];

        foreach ($sections as $section) {
            foreach ($section->groups as $group) {
                self::assertArrayNotHasKey($group->name, $placed, \sprintf('Die Gruppe "%s" steht in mehr als einem Abschnitt.', $group->name));
                $placed[$group->name] = true;
            }
        }

        // Die Reihenfolge darf abweichen — die Abschnitte ordnen anders als die Datei.
        $expected = array_keys($catalog->groups());
        $actual = array_keys($placed);
        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);

        // Jeder Abschnitt trägt seine eigene Reihe Kacheln — und seine Überschrift steht da.
        // Gezählt wird die Reihe und nicht die Überschrift: Der Demo-Bestand darunter führt
        // ebenfalls eine, und die gehört zu keinem Abschnitt.
        self::assertCount(\count($sections), $crawler->filter('.tiles'));

        $headings = $crawler->filter('.section-label')->each(static fn ($node): string => trim($node->text()));

        foreach ($sections as $section) {
            self::assertContains($this->service(TranslatorInterface::class)->trans($section->labelKey()), $headings);
        }
    }

    /**
     * Ein Zeichen steht als Zeichen da und nicht als Quelltext.
     *
     * Wird ein fertiges SVG als Zeichenkette in eine eingebundene Vorlage gereicht,
     * maskiert Twig es — die Kachel zeigte dann `&lt;svg class="icon" …`. Die Seite bleibt
     * dabei fehlerfrei, deshalb fällt es keiner Prüfung auf, die nur den Rückgabewert liest.
     */
    public function testTheTilesShowTheirIconAndNotItsMarkup(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen');

        $content = (string) $client->getResponse()->getContent();

        self::assertStringNotContainsString('&lt;svg', $content);
        self::assertCount(
            \count($this->service(SettingCatalog::class)->groups()),
            $crawler->filter('.tile__glyph svg'),
        );
    }

    public function testAGroupCarriesItsOwnSettingsAndNoOthers(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen/polling');

        $group = $this->service(SettingCatalog::class)->group('polling');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount($group->count(), $crawler->filter('.setting'));
    }

    public function testEveryGroupIsReachableFromEveryOther(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen/polling');

        $catalog = $this->service(SettingCatalog::class);

        // Ohne die Reihe müsste man für jede zweite Gruppe über die Übersicht zurück.
        self::assertCount(\count($catalog->groups()), $crawler->filter('.subnav__link'));
        self::assertCount(1, $crawler->filter('.subnav__link--active'));
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $client->request('GET', '/einstellungen/gibtesnicht');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testTheGroupSaysWhereTheDefaultApplies(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen/polling');

        self::assertStringContainsString('Vorgabewert', $crawler->filter('.setting')->first()->text());
    }

    public function testAnIntervalIsChosenFromAListThatNamesTheConsequences(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $crawler = $client->request('GET', '/einstellungen/polling');

        // Wer den Minutentakt wählt, soll dort lesen, welche Datenmenge er erzeugt — und
        // nicht in einer Fußnote darunter.
        self::assertCount(1, $crawler->filter('select[name="setting[polling.interval]"]'));
        self::assertStringContainsString('Werte im Jahr', $crawler->filter('select[name="setting[polling.interval]"]')->text());
    }

    public function testAChosenIntervalIsStored(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $this->submit($client, 'polling', ['polling.interval' => 'PT30M']);

        self::assertSame('PT30M', $this->settings()->raw('polling.interval'));
    }

    public function testAChangedValueIsStored(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $this->submit($client, 'billing', ['billing.currency' => 'CHF']);

        self::assertResponseRedirects('/einstellungen/billing');
        self::assertSame('CHF', $this->settings()->getText('billing.currency'));
    }

    public function testTheChangeNamesWhoMadeIt(): void
    {
        $client = self::createClient();
        $administrator = $this->administrator();
        $client->loginUser($administrator);

        $this->submit($client, 'billing', ['billing.currency' => 'CHF']);

        self::assertSame($administrator->getId(), $this->settings()->changedBy('billing.currency')?->getId());
    }

    public function testAValueThatDoesNotFitIsRefused(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $this->submit($client, 'polling', ['polling.interval' => 'gleich']);

        // Der Vorgabewert gilt weiter — ein Wert, der zur Art nicht passt, käme beim
        // nächsten Lesen als Fehler an einer ganz anderen Stelle heraus.
        self::assertSame('PT5M', $this->settings()->raw('polling.interval'));
    }

    public function testAnInventedSettingIsIgnored(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        $this->submit($client, 'billing', ['gibt.es.nicht' => 'egal']);

        self::assertResponseRedirects('/einstellungen/billing');
    }

    public function testAGroupLeavesTheOtherGroupsAlone(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->submit($client, 'billing', ['billing.currency' => 'CHF']);

        // Die Abfragedauer gehört nicht zu dieser Seite. Ein Formular über alle Gruppen
        // hätte sie mit übermittelt, und ein Kontrollkästchen wäre still ausgegangen.
        $this->submit($client, 'polling', ['polling.interval' => 'PT30M']);

        self::assertSame('CHF', $this->settings()->getText('billing.currency'));
    }

    public function testResettingBringsTheDefaultBack(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());
        $this->submit($client, 'billing', ['billing.currency' => 'CHF']);

        $crawler = $client->request('GET', '/einstellungen/billing');
        $client->submit($crawler->filter('form[action="/einstellungen/billing.currency/vorgabe"]')->form());

        self::assertResponseRedirects('/einstellungen/billing');
        self::assertSame('EUR', $this->settings()->getText('billing.currency'));
    }

    public function testResettingSomethingUnknownIsNotFound(): void
    {
        $client = self::createClient();
        $client->loginUser($this->administrator());

        // Erst etwas ändern, damit es überhaupt ein Formular zum Zurückstellen gibt — nur
        // dort steht die Marke, die dieser Weg verlangt.
        $this->submit($client, 'billing', ['billing.currency' => 'CHF']);
        $crawler = $client->request('GET', '/einstellungen/billing');
        $token = (string) $crawler->filter('form[action="/einstellungen/billing.currency/vorgabe"] input[name="_token"]')->attr('value');

        $client->request('POST', '/einstellungen/gibt.es.nicht/vorgabe', ['_token' => $token]);

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    /**
     * @param array<string, string> $values
     */
    private function submit(KernelBrowser $client, string $group, array $values): void
    {
        $crawler = $client->request('GET', '/einstellungen/'.$group);
        $token = (string) $crawler->filter('form[action="/einstellungen/'.$group.'"] input[name="_token"]')->attr('value');

        $client->request('POST', '/einstellungen/'.$group, ['_token' => $token, 'setting' => $values]);
    }

    private function administrator(): User
    {
        return $this->createUser('verwalter-einstellungen@example.org', UserRole::Admin);
    }

    private function settings(): SettingService
    {
        return $this->service(SettingService::class);
    }
}
