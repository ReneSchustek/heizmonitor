<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Property;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\ConnectionState;
use App\Enum\UserRole;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Integration\Fritz\FritzSmartHomeProvider;
use App\Port\Exception\AuthenticationFailedException;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ConnectionSecrets;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Verbindungen in der Oberfläche.
 *
 * Drei Zusagen tragen: Das Kennwort steht nicht im Klartext in der Datenbank, der
 * Verbindungstest nennt, woran es lag, und eine gestörte Verbindung wird erst nach
 * ausdrücklicher Freigabe wieder abgefragt.
 */
final class ConnectionControllerTest extends WebTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    public function testAViewerHasNoBusinessHere(): void
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('verbindung-betrachter@example.org'));

        $client->request('GET', '/verbindungen');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testWithoutAPropertyThePageSaysWhatIsMissing(): void
    {
        $client = $this->administratorClient();

        $crawler = $client->request('GET', '/verbindungen');

        self::assertSame(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        self::assertCount(1, $crawler->filter('.empty-state'));
    }

    public function testTheFormWarnsAgainstExposingTheSystem(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/verbindungen/neu');

        // Der Hinweis steht dort, wo die Adresse eingetragen wird — in der Dokumentation
        // läse ihn niemand, der gerade eine Adresse eintippt.
        self::assertStringContainsString('nicht ins Internet', $crawler->filter('.card')->text());
    }

    public function testAConnectionCanBeCreated(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');

        $crawler = $client->request('GET', '/verbindungen/neu');
        $client->submit($crawler->filter('form')->form(), $this->fields());

        self::assertResponseRedirects('/verbindungen');

        $connections = $this->service(SmartHomeConnectionRepository::class)->findFor($property);

        self::assertCount(1, $connections);
        self::assertSame('Anlage im Keller', $connections[0]->getName());
        self::assertSame(ConnectionState::Untested, $connections[0]->getState());
    }

    public function testThePasswordIsNotReadableInTheDatabase(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/verbindungen/neu');
        $client->submit($crawler->filter('form')->form(), $this->fields());

        $stored = $this->service(Connection::class)->fetchOne('SELECT password FROM app_smart_home_connection');

        self::assertIsString($stored);
        self::assertStringNotContainsString('geheim', $stored);
    }

    public function testAnEmptyPasswordFieldKeepsTheStoredOne(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $crawler = $client->request('GET', '/verbindungen/'.$connection->getId().'/bearbeiten');
        $client->submit($crawler->filter('form')->form(), [
            'smart_home_connection[name]' => 'Anlage neu benannt',
        ]);

        self::assertResponseRedirects('/verbindungen');

        $reloaded = $this->service(SmartHomeConnectionRepository::class)->find($connection->getId());

        self::assertInstanceOf(SmartHomeConnection::class, $reloaded);
        self::assertSame('Anlage neu benannt', $reloaded->getName());
        self::assertSame('geheim', $reloaded->getPassword());
    }

    public function testAnAddressWithoutASchemeIsRejected(): void
    {
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/verbindungen/neu');
        $client->submit($crawler->filter('form')->form(), [...$this->fields(), 'smart_home_connection[address]' => '192.168.178.1']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
    }

    public function testAPollIntervalOfNothingIsRejected(): void
    {
        // Null hieße: bei jedem Lauf abfragen.
        $client = $this->administratorClient();
        $this->createProperty('Haus');

        $crawler = $client->request('GET', '/verbindungen/neu');
        $client->submit($crawler->filter('form')->form(), [...$this->fields(), 'smart_home_connection[pollInterval]' => 'PT0S']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $client->getResponse()->getStatusCode());
    }

    public function testTheTestReportsSuccessWithoutReloadingThePage(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $client->request('POST', '/verbindungen/'.$connection->getId().'/test', [
            '_token' => $this->testToken($client),
        ]);

        $answer = json_decode((string) $client->getResponse()->getContent(), true);

        self::assertIsArray($answer);
        self::assertTrue($answer['successful']);
        self::assertStringContainsString('Attrappe', (string) $answer['message']);
    }

    public function testTheTestSaysWhatWentWrongInsteadOfJustFailing(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $token = $this->testToken($client);

        // Ohne diesen Griff startet der Testbrowser vor jeder Anfrage einen frischen Kern
        // — und die Attrappe wüsste beim Abschicken nichts mehr davon, dass sie scheitern
        // soll.
        $client->disableReboot();
        $this->service(FakeSmartHomeProvider::class)->failWith(new AuthenticationFailedException('Abgelehnt.'));

        $client->request('POST', '/verbindungen/'.$connection->getId().'/test', ['_token' => $token]);

        $answer = json_decode((string) $client->getResponse()->getContent(), true);

        self::assertIsArray($answer);
        self::assertFalse($answer['successful']);
        self::assertNotSame('', (string) $answer['message']);
    }

    public function testTheTestWithoutAFormTokenIsRefused(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $client->request('POST', '/verbindungen/'.$connection->getId().'/test');

        self::assertSame(Response::HTTP_FORBIDDEN, $client->getResponse()->getStatusCode());
    }

    public function testAConnectionCanBeSwitchedOff(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();

        $client->request('POST', '/verbindungen/'.$connection->getId().'/zustand', [
            '_token' => $this->token($client, $connection, 'zustand'),
        ]);

        self::assertResponseRedirects('/verbindungen');

        $reloaded = $this->service(SmartHomeConnectionRepository::class)->find($connection->getId());

        self::assertInstanceOf(SmartHomeConnection::class, $reloaded);
        self::assertFalse($reloaded->isActive());
        self::assertFalse($reloaded->shouldBePolled());
    }

    public function testADisturbedConnectionIsQueriedAgainOnlyAfterRelease(): void
    {
        $client = $this->administratorClient();
        $connection = $this->connection();
        $connection->failed('connection.test.rejected', 1);
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        self::assertFalse($connection->shouldBePolled());

        $client->request('POST', '/verbindungen/'.$connection->getId().'/freigeben', [
            '_token' => $this->token($client, $connection, 'freigeben'),
        ]);

        $reloaded = $this->service(SmartHomeConnectionRepository::class)->find($connection->getId());

        self::assertInstanceOf(SmartHomeConnection::class, $reloaded);
        self::assertSame(ConnectionState::Untested, $reloaded->getState());
        self::assertTrue($reloaded->shouldBePolled());
    }

    public function testAConnectionCanBeRemoved(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $connection = $this->connection($property);

        $client->request('POST', '/verbindungen/'.$connection->getId().'/entfernen', [
            '_token' => $this->token($client, $connection, 'entfernen'),
        ]);

        self::assertResponseRedirects('/verbindungen');
        self::assertSame([], $this->service(SmartHomeConnectionRepository::class)->findFor($property));
    }

    public function testAConnectionWithDevicesStaysAndSaysWhy(): void
    {
        $client = $this->administratorClient();
        $property = $this->createProperty('Haus');
        $connection = $this->connection($property);
        $this->service(SmartHomeDeviceRepository::class)->save(new SmartHomeDevice($connection, 'ext-1', 'Thermostat'));

        $client->request('POST', '/verbindungen/'.$connection->getId().'/entfernen', [
            '_token' => $this->token($client, $connection, 'entfernen'),
        ]);

        self::assertResponseRedirects('/verbindungen');
        $crawler = $client->followRedirect();
        self::assertStringContainsString('1 Gerät', $crawler->filter('body')->text());
        self::assertCount(1, $this->service(SmartHomeConnectionRepository::class)->findFor($property));
    }

    public function testTheListShowsWhatHappenedLast(): void
    {
        $client = $this->administratorClient();
        $this->connection();

        $crawler = $client->request('GET', '/verbindungen');

        self::assertStringContainsString('Noch nicht geprüft', $crawler->filter('.card')->text());
    }

    /**
     * Die Angaben des Formulars.
     *
     * Die Attrappe steht hier nicht zur Auswahl. Sie erfindet Werte und sagt das selbst;
     * eine Verbindung darauf anzulegen hieße, erfundene Messwerte in einen echten Bestand zu
     * holen. Geprüft wird deshalb mit dem Anbieter, den auch ein Betreiber wählen würde.
     *
     * @return array<string, string>
     */
    private function fields(): array
    {
        return [
            'smart_home_connection[name]' => 'Anlage im Keller',
            'smart_home_connection[providerKind]' => FritzSmartHomeProvider::KIND,
            'smart_home_connection[address]' => 'http://anlage.example',
            'smart_home_connection[username]' => 'monitor',
            'smart_home_connection[password]' => 'geheim',
        ];
    }

    private function connection(?object $property = null): SmartHomeConnection
    {
        $property ??= $this->createProperty('Haus');
        \assert($property instanceof Property);

        $connection = new SmartHomeConnection($property, 'Anlage', FakeSmartHomeProvider::KIND, 'http://anlage.example');
        $connection->setUsername('monitor');
        $connection->setPassword('geheim');

        $this->service(ConnectionSecrets::class)->save($connection);

        return $connection;
    }

    private function administratorClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser($this->createUser('verbindung-verwalter@example.org', UserRole::Admin));

        return $client;
    }

    /**
     * Die Formularmarke aus der Seite, nicht aus dem Container: So wird nebenbei geprüft,
     * dass die Seite sie überhaupt mitliefert.
     */
    private function token(KernelBrowser $client, SmartHomeConnection $connection, string $action): string
    {
        $crawler = $client->request('GET', '/verbindungen');
        $path = '/verbindungen/'.$connection->getId().'/'.$action;

        return (string) $crawler->filter('form[action="'.$path.'"] input[name="_token"]')->attr('value');
    }

    /**
     * Die Marke des Verbindungstests steht als Angabe am Abschnitt: Der Test läuft über
     * ein Skript und nicht über ein abgeschicktes Formular.
     */
    private function testToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/verbindungen');

        return (string) $crawler->filter('[data-connection-test-token-value]')->attr('data-connection-test-token-value');
    }
}
