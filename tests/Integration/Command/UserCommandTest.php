<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Die Konsolenbefehle sind der einzige Weg zum ersten Konto. Wenn sie nicht tun, was sie
 * sollen, kommt niemand in eine frische Installation hinein.
 */
final class UserCommandTest extends KernelTestCase
{
    use CreatesUsers;

    public function testCreatesTheFirstAccount(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:create');
        $tester->setInputs(['ein-langes-kennwort']);
        $exitCode = $tester->execute(['email' => 'First@Example.ORG', 'display-name' => 'Erste Person']);

        self::assertSame(Command::SUCCESS, $exitCode);

        $user = $this->service(UserRepository::class)->findOneByEmail('first@example.org');

        self::assertNotNull($user);
        self::assertSame('Erste Person', $user->getDisplayName());
        self::assertContains('ROLE_ADMIN', $user->getRoles());

        // Angelegt wird ein Hash, kein Klartext — und er passt zur Eingabe.
        self::assertNotSame('ein-langes-kennwort', $user->getPassword());
        self::assertTrue($this->service(UserPasswordHasherInterface::class)
            ->isPasswordValid($user, 'ein-langes-kennwort'));
    }

    public function testRefusesASecondAccountForTheSameAddress(): void
    {
        self::bootKernel();
        $this->createUser('duplicate@example.org');

        $tester = $this->tester('app:user:create');
        $tester->setInputs(['ein-langes-kennwort']);
        $exitCode = $tester->execute(['email' => 'DUPLICATE@example.org', 'display-name' => 'Zweite']);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('bereits ein Konto', $tester->getDisplay());
    }

    public function testRefusesAnUnknownRole(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:create');
        $exitCode = $tester->execute([
            'email' => 'role@example.org',
            'display-name' => 'Rolle',
            '--role' => 'chef',
        ]);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('Unbekannte Rolle', $tester->getDisplay());
    }

    public function testRefusesAnAddressThatIsNoAddress(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:create');
        $exitCode = $tester->execute(['email' => 'keine-adresse', 'display-name' => 'Ohne']);

        self::assertSame(Command::INVALID, $exitCode);
    }

    public function testRefusesADisplayNameTheColumnCannotHold(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:create');
        $exitCode = $tester->execute(['email' => 'long@example.org', 'display-name' => str_repeat('a', 121)]);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('Anzeigename', $tester->getDisplay());
    }

    public function testRefusesAShortPassword(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:create');
        $tester->setInputs(['kurz']);
        $exitCode = $tester->execute(['email' => 'short@example.org', 'display-name' => 'Kurz']);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertNull($this->service(UserRepository::class)->findOneByEmail('short@example.org'));
    }

    public function testChangesTheRoleOfAnAccount(): void
    {
        self::bootKernel();
        $this->createUser('promote@example.org');

        $tester = $this->tester('app:user:promote');
        $exitCode = $tester->execute(['email' => 'promote@example.org', 'role' => 'admin']);

        self::assertSame(Command::SUCCESS, $exitCode);

        $user = $this->service(UserRepository::class)->findOneByEmail('promote@example.org');

        self::assertNotNull($user);
        // Die Rolle wird gesetzt, nicht ergänzt.
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testThePromoteCommandRefusesAnUnknownRole(): void
    {
        self::bootKernel();
        $this->createUser('role2@example.org');

        $tester = $this->tester('app:user:promote');
        $exitCode = $tester->execute(['email' => 'role2@example.org', 'role' => 'chef']);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('Unbekannte Rolle', $tester->getDisplay());
    }

    public function testComplainsAboutAnUnknownAccount(): void
    {
        self::bootKernel();

        $tester = $this->tester('app:user:promote');

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'missing@example.org', 'role' => 'admin']));
        self::assertStringContainsString('Kein Konto', $tester->getDisplay());
    }

    public function testDisablesAndReleasesAnAccount(): void
    {
        self::bootKernel();
        $this->createUser('disable@example.org', UserRole::Viewer);

        $tester = $this->tester('app:user:disable');

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'disable@example.org']));
        self::assertFalse($this->reload('disable@example.org'));

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'disable@example.org', '--enable' => true]));
        self::assertTrue($this->reload('disable@example.org'));
    }

    public function testTheDisableCommandComplainsAboutAnUnknownAccount(): void
    {
        self::bootKernel();

        self::assertSame(
            Command::FAILURE,
            $this->tester('app:user:disable')->execute(['email' => 'missing@example.org']),
        );
    }

    private function reload(string $email): bool
    {
        $user = $this->service(UserRepository::class)->findOneByEmail($email);

        self::assertNotNull($user);

        return $user->isActive();
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($name));
    }
}
