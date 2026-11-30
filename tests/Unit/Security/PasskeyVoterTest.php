<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Passkey;
use App\Entity\User;
use App\Security\Voter\PasskeyVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Wer einen Passkey verwalten darf.
 *
 * Die Zuordnung läuft über die Kennung des Kontos. Zwei frisch erzeugte Konten haben beide
 * keine — der Voter darf sie deshalb nicht für dasselbe halten.
 */
#[CoversClass(PasskeyVoter::class)]
final class PasskeyVoterTest extends TestCase
{
    public function testTheOwnerMayManageHisPasskey(): void
    {
        $owner = $this->user(7);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote(new UsernamePasswordToken($owner, 'main'), $this->passkey($owner)),
        );
    }

    public function testSomebodyElseMayNot(): void
    {
        $owner = $this->user(7);
        $other = $this->user(8);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(new UsernamePasswordToken($other, 'main'), $this->passkey($owner)),
        );
    }

    public function testNobodySignedInMayNot(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(new NullToken(), $this->passkey($this->user(7))),
        );
    }

    public function testAnAccountWithoutIdentifierIsNobodysOwner(): void
    {
        // Beide Konten sind ungespeichert und haben keine Kennung. Würde der Voter zwei
        // fehlende Kennungen für gleich halten, gehörte jeder Passkey jedem.
        $owner = new User('a@example.org', 'A', 'de', 'Europe/Berlin', $this->moment());
        $other = new User('b@example.org', 'B', 'de', 'Europe/Berlin', $this->moment());

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(new UsernamePasswordToken($other, 'main'), $this->passkey($owner)),
        );
    }

    private function vote(TokenInterface $token, Passkey $passkey): int
    {
        return (new PasskeyVoter())->vote($token, $passkey, [PasskeyVoter::MANAGE]);
    }

    private function passkey(User $owner): Passkey
    {
        return new Passkey($owner, 'Y3JlZGVudGlhbA==', 'Ein Schlüssel', '{}', $this->moment());
    }

    /**
     * Ein Konto mit Kennung — die vergibt sonst die Datenbank, und die ist hier nicht
     * beteiligt.
     */
    private function user(int $id): User
    {
        $user = new User(\sprintf('konto-%d@example.org', $id), 'Konto', 'de', 'Europe/Berlin', $this->moment());

        $identifier = new \ReflectionProperty(User::class, 'id');
        $identifier->setValue($user, $id);

        return $user;
    }

    private function moment(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-08-30T09:00:00+00:00');
    }
}
