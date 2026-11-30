<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Repository\UserRepository;
use App\Security\TwoFactor\BackupCodeManager;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Weg zurück für ein ausgesperrtes Konto.
 *
 * Ohne diesen Befehl wäre der zweite Faktor eine Einbahnstraße: Wer sein Telefon verliert
 * und seine Ersatzcodes dazu, käme nie wieder an sein eigenes Konto.
 */
final class UserTwoFactorDisableCommandTest extends KernelTestCase
{
    use CreatesUsers;

    public function testOpensAnAccountThatLockedItselfOut(): void
    {
        self::bootKernel();
        $user = $this->createUser('ausgesperrt@example.org');
        $this->enableTotp($user);
        $user->setEmailAuthEnabled(true);
        $this->service(BackupCodeManager::class)->generate($user);
        $this->service(TwoFactorPersister::class)->persist($user);

        $tester = $this->tester();
        $exitCode = $tester->execute(['email' => 'ausgesperrt@example.org']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertFalse($user->isTotpAuthenticationEnabled());
        self::assertFalse($user->isEmailAuthEnabled());
    }

    public function testLeavesNoBackupCodeBehind(): void
    {
        self::bootKernel();
        $user = $this->createUser('restlos@example.org');
        $this->enableTotp($user);
        $this->service(BackupCodeManager::class)->generate($user);

        $this->tester()->execute(['email' => 'restlos@example.org']);

        self::assertSame(0, $user->countBackupCodes());
    }

    public function testTheAccountStaysUsableAfterwards(): void
    {
        self::bootKernel();
        $user = $this->createUser('weiterhin@example.org');
        $this->enableTotp($user);

        $this->tester()->execute(['email' => 'weiterhin@example.org']);

        // Das Kennwort bleibt unangetastet — abgeschaltet wird der zweite Faktor, nicht
        // der Zugang.
        $reloaded = $this->service(UserRepository::class)->findOneByEmail('weiterhin@example.org');
        self::assertNotNull($reloaded);
        self::assertSame($user->getPassword(), $reloaded->getPassword());
        self::assertTrue($reloaded->isActive());
    }

    public function testReportsAnUnknownAccount(): void
    {
        self::bootKernel();

        $tester = $this->tester();
        $exitCode = $tester->execute(['email' => 'niemand@example.org']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('Kein Konto', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find('app:user:2fa:disable'));
    }
}
