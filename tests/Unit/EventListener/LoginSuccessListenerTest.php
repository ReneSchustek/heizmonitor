<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\LoginSuccessListener;
use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Der Zeitstempel der letzten Anmeldung.
 *
 * Er wird nur an einem eigenen Konto vermerkt; jeder andere Benutzertyp bleibt unberührt.
 */
#[CoversClass(LoginSuccessListener::class)]
final class LoginSuccessListenerTest extends TestCase
{
    public function testIgnoresAUserThatIsNotOurOwn(): void
    {
        // Eine andere Firewall oder ein anderes Prüfverfahren kann einen anderen
        // Benutzertyp liefern. Der Zeitstempel gehört an unser Konto, also bleibt alles
        // andere unberührt — statt an einem fremden Objekt eine Methode zu suchen.
        $foreign = new InMemoryUser('fremd', null);

        $users = $this->createMock(UserRepository::class);
        $users->expects(self::never())->method('save');

        $listener = new LoginSuccessListener($users, new MockClock());
        $listener($this->event($foreign));
    }

    private function event(InMemoryUser $user): LoginSuccessEvent
    {
        $badge = new UserBadge($user->getUserIdentifier(), static fn (): InMemoryUser => $user);

        return new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport($badge),
            new UsernamePasswordToken($user, 'main'),
            new Request(),
            null,
            'main',
        );
    }
}
