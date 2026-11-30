<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Command\UserPasswordCommand;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Ein vergessenes Kennwort hat ohne diesen Befehl keinen Weg zurück.
 */
final class UserPasswordCommandTest extends KernelTestCase
{
    use CreatesUsers;

    private const string NEW_PASSWORD = 'ein-neues-langes-kennwort';

    public function testTheNewPasswordLeadsInAndTheOldOneNoLonger(): void
    {
        self::bootKernel();
        $this->createUser('vergessen@example.org');

        $tester = $this->tester();
        $tester->setInputs([self::NEW_PASSWORD, self::NEW_PASSWORD]);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'vergessen@example.org']));

        $user = $this->service(UserRepository::class)->findOneByEmail('vergessen@example.org');
        self::assertNotNull($user);

        $hasher = $this->service(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($user, self::NEW_PASSWORD));
        self::assertFalse($hasher->isPasswordValid($user, self::TEST_PASSWORD));
    }

    public function testRefusesTwoDifferentEntries(): void
    {
        self::bootKernel();
        $user = $this->createUser('vertippt@example.org');
        $before = $user->getPassword();

        $tester = $this->tester();
        $tester->setInputs([self::NEW_PASSWORD, 'ein-anderes-langes-kennwort']);

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'vertippt@example.org']));
        self::assertSame($before, $user->getPassword());
    }

    public function testRefusesAShortPassword(): void
    {
        self::bootKernel();
        $user = $this->createUser('kurz@example.org');
        $before = $user->getPassword();

        $tester = $this->tester();
        $tester->setInputs(['kurz', 'kurz']);

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'kurz@example.org']));
        self::assertStringContainsString('mindestens', $tester->getDisplay());
        self::assertSame($before, $user->getPassword());
    }

    public function testComplainsAboutAnUnknownAccount(): void
    {
        self::bootKernel();

        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'niemand@example.org']));
        self::assertStringContainsString('Kein Konto', $tester->getDisplay());
    }

    public function testALockedAccountStaysLockedAndIsToldSo(): void
    {
        self::bootKernel();
        $this->createUser('gesperrt@example.org', active: false);

        $tester = $this->tester();
        $tester->setInputs([self::NEW_PASSWORD, self::NEW_PASSWORD]);

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'gesperrt@example.org']));
        self::assertStringContainsString('app:user:disable', $tester->getDisplay());

        $user = $this->service(UserRepository::class)->findOneByEmail('gesperrt@example.org');
        self::assertNotNull($user);
        self::assertFalse($user->isActive());
    }

    public function testTheLogNamesTheOccasionAndNeverThePassword(): void
    {
        self::bootKernel();
        $this->createUser('protokoll@example.org');
        $handler = new TestHandler();

        // Der Befehl bekommt einen eigenen Logger, damit die Prüfung jede Zeile sieht, die er
        // schreibt — unabhängig davon, wohin der Kanal im Container führt.
        $application = new Application(self::$kernel ?? self::bootKernel());
        $application->all();
        $application->addCommand(new UserPasswordCommand(
            $this->service(UserRepository::class),
            $this->service(UserPasswordHasherInterface::class),
            $this->service(TranslatorInterface::class),
            new Logger('probe', [$handler]),
        ));

        $tester = new CommandTester($application->find('app:user:password'));
        $tester->setInputs([self::NEW_PASSWORD, self::NEW_PASSWORD]);
        $tester->execute(['email' => 'protokoll@example.org']);

        self::assertTrue($handler->hasNoticeThatContains('über die Konsole neu gesetzt'));

        foreach ($handler->getRecords() as $record) {
            self::assertStringNotContainsString(self::NEW_PASSWORD, $record->message.json_encode($record->context, \JSON_THROW_ON_ERROR));
        }
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:user:password'));
    }
}
