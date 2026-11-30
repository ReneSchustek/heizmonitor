<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\NotificationChannel;
use App\Entity\SmartHomeConnection;
use App\Entity\Webhook;
use App\Enum\NotificationChannelKind;
use App\Repository\NotificationChannelRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\UserRepository;
use App\Repository\WebhookRepository;
use App\Security\SecretCipher;
use App\Tests\Support\CreatesStructure;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Schlüsselwechsel.
 *
 * Ohne ihn wäre `APP_SECRET` ein Wert, den man nie wieder anfassen kann: Ein Wechsel
 * nähme jedem Konto seinen zweiten Faktor.
 */
final class SecretsRekeyCommandTest extends KernelTestCase
{
    use CreatesStructure;
    use CreatesUsers;

    private const string PREVIOUS_SECRET = 'das-bisherige-anwendungsgeheimnis';

    public function testTurnsAnOldSecretIntoACurrentOne(): void
    {
        self::bootKernel();
        $user = $this->createUser('wechsel@example.org');
        $user->setEncryptedTotpSecret((new SecretCipher(self::PREVIOUS_SECRET))->encrypt('JBSWY3DPEHPK3PXP'));
        $this->service(UserRepository::class)->save($user);

        $exitCode = $this->rekeyWith(self::PREVIOUS_SECRET);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame('JBSWY3DPEHPK3PXP', $this->service(SecretCipher::class)->decrypt(
            (string) $user->getEncryptedTotpSecret(),
        ));
    }

    public function testTurnsTheSecretsOfConnectionsChannelsAndWebhooks(): void
    {
        // Ein Wechsel, der nur die Konten mitnimmt, ließe die Verbindung zur Anlage mit einem
        // unlesbaren Kennwort zurück — und das fiele erst bei der nächsten Abfrage auf.
        self::bootKernel();
        $previous = new SecretCipher(self::PREVIOUS_SECRET);
        $property = $this->createProperty('Haus');

        $connection = new SmartHomeConnection($property, 'Anlage', 'fake', 'http://anlage.example');
        $connection->setEncryptedPassword($previous->encrypt('kennwort-der-anlage'));
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $channel = new NotificationChannel($property, 'Telefon', NotificationChannelKind::Ntfy);
        $channel->setEncryptedSecret($previous->encrypt('geheimnis-des-versandwegs'));
        $this->service(NotificationChannelRepository::class)->save($channel);

        $webhook = new Webhook($property, 'Ziel', 'https://ziel.example', $this->service(ClockInterface::class)->now());
        $webhook->setEncryptedSecret($previous->encrypt('signatur-des-ziels'));
        $this->service(WebhookRepository::class)->save($webhook);

        self::assertSame(Command::SUCCESS, $this->rekeyWith(self::PREVIOUS_SECRET));

        $current = $this->service(SecretCipher::class);
        self::assertSame('kennwort-der-anlage', $current->decrypt((string) $connection->getEncryptedPassword()));
        self::assertSame('geheimnis-des-versandwegs', $current->decrypt((string) $channel->getEncryptedSecret()));
        self::assertSame('signatur-des-ziels', $current->decrypt((string) $webhook->getEncryptedSecret()));
    }

    public function testNamesTheConnectionItCannotRead(): void
    {
        self::bootKernel();
        $connection = new SmartHomeConnection($this->createProperty('Haus'), 'Keller', 'fake', 'http://keller.example');
        $connection->setEncryptedPassword((new SecretCipher('ein-ganz-anderes-geheimnis'))->encrypt('kennwort'));
        $this->service(SmartHomeConnectionRepository::class)->save($connection);

        $tester = $this->tester();
        $tester->setInputs([self::PREVIOUS_SECRET]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Kennwort der Verbindung „Keller"', $tester->getDisplay());
    }

    public function testLeavesAlreadyCurrentSecretsAlone(): void
    {
        self::bootKernel();
        $user = $this->createUser('bestand@example.org');
        $this->enableTotp($user);
        $before = $user->getEncryptedTotpSecret();

        $this->rekeyWith(self::PREVIOUS_SECRET);

        self::assertSame($before, $user->getEncryptedTotpSecret());
    }

    public function testSaysSoWhenTheSecretHasNotChanged(): void
    {
        self::bootKernel();

        $tester = $this->tester();
        // Der APP_SECRET der Testumgebung (`.env.test`).
        $tester->setInputs(['$ecretf0rt3st']);
        $exitCode = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('ist das aktuelle', $tester->getDisplay());
    }

    public function testReportsSecretsThatFitNeitherKey(): void
    {
        self::bootKernel();
        $user = $this->createUser('dritte-fassung@example.org');
        $user->setEncryptedTotpSecret((new SecretCipher('ein-ganz-anderes-geheimnis'))->encrypt('JBSWY3DPEHPK3PXP'));
        $this->service(UserRepository::class)->save($user);

        $tester = $this->tester();
        $tester->setInputs([self::PREVIOUS_SECRET]);
        $exitCode = $tester->execute([]);

        // Teilfehler werden als Teilfehler gemeldet, nicht als pauschaler Erfolg.
        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('app:user:2fa:disable', $tester->getDisplay());
    }

    public function testRefusesAnEmptySecret(): void
    {
        self::bootKernel();

        $tester = $this->tester();
        $tester->setInputs(['']);

        self::assertSame(Command::FAILURE, $tester->execute([]));
    }

    public function testTheDryRunChangesNothing(): void
    {
        self::bootKernel();
        $user = $this->createUser('probelauf@example.org');
        $user->setEncryptedTotpSecret((new SecretCipher(self::PREVIOUS_SECRET))->encrypt('JBSWY3DPEHPK3PXP'));
        $this->service(UserRepository::class)->save($user);
        $before = $user->getEncryptedTotpSecret();

        $tester = $this->tester();
        $tester->setInputs([self::PREVIOUS_SECRET]);
        $tester->execute(['--dry-run' => true]);

        self::assertSame($before, $user->getEncryptedTotpSecret());
    }

    private function rekeyWith(string $previous): int
    {
        $tester = $this->tester();
        $tester->setInputs([$previous]);

        return $tester->execute([]);
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:secrets:rekey'));
    }
}
