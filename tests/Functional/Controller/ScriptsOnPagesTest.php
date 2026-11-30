<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Was die Seite an Skripten mitbringt.
 *
 * Nichts darf aus einer `data:`-Quelle kommen. Der AssetMapper legt eine aus JavaScript
 * eingeführte Stilvorlage als `data:`-Modul in die Importkarte. Verbietet die
 * Sicherheitsregel `data:` für Skripte, und das soll sie, scheitert die ganze Einfuhrkette.
 * Die Seite kommt dann, sieht richtig aus und meldet nichts, aber keine Schaltfläche, die an
 * JavaScript hängt, tut noch etwas. Die Stilvorlage steht deshalb als eigenes Element in der
 * Grundvorlage.
 */
final class ScriptsOnPagesTest extends WebTestCase
{
    public function testTheImportMapNamesNoDataUrl(): void
    {
        $client = self::createClient();
        $client->request('GET', '/anmelden', server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        $content = (string) $client->getResponse()->getContent();

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('<script type="importmap">', $content);
        self::assertStringNotContainsString('data:application/javascript', $content);
    }

    public function testTheStyleSheetComesAsItsOwnElement(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/anmelden', server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        self::assertCount(1, $crawler->filter('link[rel="stylesheet"]'));
    }
}
