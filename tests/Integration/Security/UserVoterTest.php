<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\User;
use App\Enum\UserRole;
use App\Security\Voter\UserVoter;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Der Voter am echten Entscheidungsweg, nicht an einer Nachbildung.
 *
 * Die Rollenhierarchie steht in der Konfiguration, nicht im Voter. Ein Test mit einem
 * nachgebauten Prüfer würde sie überspringen — und genau dort steckt die Aussage, dass ein
 * Verwalter auch alles darf, was ein Betrachter darf.
 */
final class UserVoterTest extends KernelTestCase
{
    use CreatesUsers;

    public function testEverybodyMayEditTheirOwnAccount(): void
    {
        self::bootKernel();
        $viewer = $this->createUser('own@example.org');

        self::assertTrue($this->decide($viewer, UserVoter::EDIT, $viewer));
    }

    public function testAViewerMayNotTouchAForeignAccount(): void
    {
        self::bootKernel();
        $viewer = $this->createUser('viewer@example.org');
        $other = $this->createUser('other@example.org');

        self::assertFalse($this->decide($viewer, UserVoter::EDIT, $other));
        self::assertFalse($this->decide($viewer, UserVoter::VIEW, $other));
    }

    public function testAnAdminMayTouchAnyAccount(): void
    {
        self::bootKernel();
        $admin = $this->createUser('admin@example.org', UserRole::Admin);
        $other = $this->createUser('other2@example.org');

        self::assertTrue($this->decide($admin, UserVoter::EDIT, $other));
    }

    public function testRefusesWhenTheTokenCarriesNoAccountOfOurs(): void
    {
        self::bootKernel();
        $subject = $this->createUser('subject@example.org');

        $foreign = new InMemoryUser('fremd', null, ['ROLE_USER']);
        $this->service(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($foreign, 'main', ['ROLE_USER']));

        self::assertFalse($this->security()->isGranted(UserVoter::EDIT, $subject));
    }

    public function testTheRoleHierarchyReachesTheViewerRole(): void
    {
        self::bootKernel();
        $admin = $this->createUser('admin2@example.org', UserRole::Admin);

        $this->signIn($admin);

        // In getRoles() steht nur ROLE_ADMIN. Dass daraus auch ROLE_VIEWER folgt, entscheidet
        // die Hierarchie — und genau darauf verlässt sich der Voter.
        self::assertTrue($this->security()->isGranted('ROLE_VIEWER'));
    }

    private function decide(User $current, string $attribute, User $subject): bool
    {
        $this->signIn($current);

        return $this->security()->isGranted($attribute, $subject);
    }

    private function signIn(User $user): void
    {
        $this->service(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function security(): Security
    {
        return $this->service(Security::class);
    }
}
