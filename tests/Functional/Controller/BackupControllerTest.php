<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Enum\BackupScope;
use App\Enum\UserRole;
use App\Repository\RoomRepository;
use App\Service\Backup\BackupService;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\EmptiesGeneratedFiles;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sicherung, Vorschau und vollständige Löschung in der Oberfläche.
 *
 * Die Löschung verlangt den Namen des Objekts. Ein „ja" klickt man aus Versehen; einen
 * Namen abzuschreiben, während daneben steht, was verloren geht, tut man nicht nebenbei.
 *
 * Das Einspielen selbst steht hier nicht: Ein `psql`-Lauf mitten in der Prüfstrecke risse
 * ihr die Tabellen unter den Füßen weg. Es ist gegen eine getrennte Datenbank erprobt.
 */
final class BackupControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;
    use EmptiesGeneratedFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyGeneratedFiles();
    }

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('sicherung-betrachter@example.org'));

        $client->request('GET', '/sicherung');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testThePageNamesWhatIsMissingFromABackup(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/sicherung');

        self::assertResponseIsSuccessful();
        // Der Vermerk über den Schlüssel steht vor dem Anlegen, nicht danach.
        self::assertStringContainsString('getrennt gesichert', $crawler->text());
    }

    public function testABackupIsCreatedAndListed(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/sicherung');
        $client->submitForm('Sicherung anlegen');
        $crawler = $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertNotSame([], $this->service(BackupService::class)->existing());
        self::assertStringContainsString('sicherung-voll-', $crawler->text());
    }

    public function testABackupCanBeDownloadedAndRemoved(): void
    {
        $client = $this->administratorClient();
        $name = basename($this->service(BackupService::class)->create(BackupScope::WithoutMeasurements));

        $client->request('GET', '/sicherung/'.$name.'/datei');
        self::assertResponseIsSuccessful();

        // Heruntergeladen heißt: als Anhang, unter ihrem Namen und mit Inhalt.
        $download = $client->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $download);
        self::assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        self::assertStringContainsString($name, (string) $download->headers->get('Content-Disposition'));
        self::assertGreaterThan(0, $download->getFile()->getSize());

        $client->request('GET', '/sicherung');
        $client->submitForm('Entfernen');

        self::assertResponseRedirects('/sicherung');
        self::assertNotContains($name, $this->service(BackupService::class)->existing());
    }

    public function testTheFileOfAnUnknownBackupIsNotThere(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/sicherung/gibtsnicht.zip/datei');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testThePreviewNamesBothNumbersSideBySide(): void
    {
        $client = $this->administratorClient();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');
        $name = basename($this->service(BackupService::class)->create(BackupScope::WithoutMeasurements));

        $crawler = $client->request('GET', '/sicherung/'.$name.'/vorschau');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('app_room', $crawler->text());
        self::assertStringContainsString('überschreibt alles', $crawler->text());
        self::assertGreaterThan(0, $crawler->filter('form[action$="einspielen"]')->count());
    }

    public function testThePreviewOfAnUnknownBackupIsNotThere(): void
    {
        $client = $this->administratorClient();

        $client->request('GET', '/sicherung/gibtsnicht.zip/vorschau');

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testAnUnknownBackupCannotBePlayedBackEither(): void
    {
        $client = $this->administratorClient();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');
        $name = basename($this->service(BackupService::class)->create(BackupScope::WithoutMeasurements));

        $crawler = $client->request('GET', '/sicherung/'.$name.'/vorschau');
        $token = (string) $crawler->filter('form[action$="einspielen"] input[name="_token"]')->attr('value');

        // Dieselbe Freigabe, ein anderer Name: Es gibt nichts einzuspielen.
        $client->request('POST', '/sicherung/gibtsnicht.zip/einspielen', ['_token' => $token]);

        self::assertSame(Response::HTTP_NOT_FOUND, $client->getResponse()->getStatusCode());
    }

    public function testThePurgeNeedsTheNameOfTheProperty(): void
    {
        $client = $this->administratorClient();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $client->request('GET', '/sicherung');
        $client->submitForm('Alles löschen', ['name' => 'Falscher Name']);
        $crawler = $client->followRedirect();

        self::assertStringContainsString('Der Name stimmt nicht', $crawler->text());
        self::assertCount(1, $this->service(RoomRepository::class)->findAll());
    }

    public function testWithTheRightNameEverythingIsGone(): void
    {
        $client = $this->administratorClient();
        $this->createRoom($this->createUnit($this->createProperty('Haus'), 'Wohnung'), 'Wohnzimmer');

        $client->request('GET', '/sicherung');
        $client->submitForm('Alles löschen', ['name' => 'Haus']);

        self::assertResponseRedirects('/sicherung');
        self::assertSame([], $this->service(RoomRepository::class)->findAll());
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->loginUser($this->createUser('sicherung-verwalter@example.org', UserRole::Admin));

        return $client;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
