<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Das Konten-Repository: Suche über die Adresse und Fortschreiben des Kennwort-Hashes.
 *
 * Eine Adresse wird ohne Rücksicht auf Groß- und Kleinschreibung und Leerzeichen am Rand
 * gefunden, weil dieselbe Person sie bei jeder Anmeldung anders tippen kann.
 */
final class UserRepositoryTest extends KernelTestCase
{
    use CreatesUsers;

    public function testKnowsWhetherAnybodyExistsYet(): void
    {
        self::bootKernel();

        self::assertTrue($this->service(UserRepository::class)->isEmpty());

        $this->createUser('first@example.org');

        self::assertFalse($this->service(UserRepository::class)->isEmpty());
    }

    public function testFindsAnAccountRegardlessOfHowTheAddressWasTyped(): void
    {
        self::bootKernel();
        $this->createUser('mixed@example.org');

        $users = $this->service(UserRepository::class);

        self::assertNotNull($users->findOneByEmail('MIXED@Example.ORG'));
        self::assertNotNull($users->findOneByEmail('  mixed@example.org  '));
        self::assertNull($users->findOneByEmail('missing@example.org'));
    }

    public function testLiftsAnOutdatedPasswordHash(): void
    {
        self::bootKernel();
        $user = $this->createUser('old@example.org');

        $this->service(UserRepository::class)->upgradePassword($user, 'ein-neuerer-hash');

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('old@example.org');

        self::assertNotNull($reloaded);
        self::assertSame('ein-neuerer-hash', $reloaded->getPassword());
    }

    public function testRefusesToLiftTheHashOfAForeignUserType(): void
    {
        self::bootKernel();

        $this->expectException(UnsupportedUserException::class);

        $this->service(UserRepository::class)->upgradePassword(new InMemoryUser('fremd', 'hash'), 'neu');
    }

    public function testKeepsTheStoredValuesOfAnAccount(): void
    {
        self::bootKernel();
        $created = $this->createUser('values@example.org');

        $reloaded = $this->service(UserRepository::class)->findOneByEmail('values@example.org');

        self::assertInstanceOf(User::class, $reloaded);
        self::assertSame('de', $reloaded->getLocale());
        self::assertSame('Europe/Berlin', $reloaded->getTimezone());
        self::assertSame($created->getCreatedAt()->getTimestamp(), $reloaded->getCreatedAt()->getTimestamp());
    }
}
