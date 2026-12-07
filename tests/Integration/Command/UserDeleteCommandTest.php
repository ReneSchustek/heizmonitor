<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Enum\UserRole;
use App\Repository\AuditLogRepository;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Das Löschen eines Kontos: Danach darf sein Name nirgends mehr im Protokoll stehen.
 */
final class UserDeleteCommandTest extends KernelTestCase
{
    use CreatesUsers;

    public function testADeletedAccountLeavesNoNameInTheChangeLog(): void
    {
        self::bootKernel();
        $this->createUser('bleibt@example.org', UserRole::Admin);
        $user = $this->createUser('geht@example.org');
        $id = (int) $user->getId();

        $tester = $this->tester();
        $tester->execute(['email' => 'geht@example.org', '--force' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertNull($this->service(UserRepository::class)->findOneByEmail('geht@example.org'));

        $entries = $this->service(AuditLogRepository::class)->findBy(['subjectType' => 'user', 'subjectId' => (string) $id]);
        self::assertNotSame([], $entries);

        foreach ($entries as $entry) {
            $this->service(\Doctrine\ORM\EntityManagerInterface::class)->refresh($entry);
            self::assertStringNotContainsString('geht@example.org', json_encode($entry->getChanges(), \JSON_THROW_ON_ERROR));
        }
    }

    public function testTheLastAdministratorStays(): void
    {
        self::bootKernel();
        $this->createUser('allein@example.org', UserRole::Admin);

        $tester = $this->tester();
        $tester->execute(['email' => 'allein@example.org', '--force' => true]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertNotNull($this->service(UserRepository::class)->findOneByEmail('allein@example.org'));
    }

    public function testWithoutAYesNothingHappens(): void
    {
        self::bootKernel();
        $this->createUser('unentschlossen@example.org');

        $tester = $this->tester();
        $tester->setInputs(['no']);
        $tester->execute(['email' => 'unentschlossen@example.org']);

        self::assertNotNull($this->service(UserRepository::class)->findOneByEmail('unentschlossen@example.org'));
    }

    private function tester(): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:user:delete'));
    }
}
