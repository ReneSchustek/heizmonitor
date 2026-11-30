<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Message\SendTwoFactorAuthCode;
use App\MessageHandler\SendTwoFactorAuthCodeHandler;
use App\Security\TwoFactor\TwoFactorPersister;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;

/**
 * Der Arbeiter, der den Anmeldecode verschickt.
 *
 * Er liest den Code beim Versand frisch aus dem Konto. Deshalb muss er mit einem Auftrag
 * umgehen können, dessen Konto es nicht mehr gibt oder das den Weg inzwischen abgeschaltet
 * hat — beides ist im Betrieb möglich, weil zwischen Auftrag und Versand Zeit vergeht.
 */
final class SendTwoFactorAuthCodeHandlerTest extends KernelTestCase
{
    use CreatesUsers;
    use MailerAssertionsTrait;

    public function testSendsTheCodeThatIsStoredWithTheAccount(): void
    {
        self::bootKernel();
        $user = $this->createUser('empfang@example.org');
        $user->setEmailAuthEnabled(true);
        $user->setEmailAuthCode('654321');
        $this->service(TwoFactorPersister::class)->persist($user);

        $this->handle((int) $user->getId());

        self::assertEmailCount(1);
    }

    public function testAnAccountThatIsGoneGetsNothing(): void
    {
        self::bootKernel();

        $this->handle(999999);

        self::assertEmailCount(0);
    }

    public function testAnAccountThatSwitchedTheWayOffGetsNothing(): void
    {
        self::bootKernel();
        $user = $this->createUser('abgeschaltet@example.org');

        $this->handle((int) $user->getId());

        self::assertEmailCount(0);
    }

    public function testWithoutAStoredCodeNothingLeaves(): void
    {
        self::bootKernel();
        $user = $this->createUser('ohnecode@example.org');
        $user->setEmailAuthEnabled(true);
        $this->service(TwoFactorPersister::class)->persist($user);

        $this->handle((int) $user->getId());

        self::assertEmailCount(0);
    }

    private function handle(int $userId): void
    {
        ($this->service(SendTwoFactorAuthCodeHandler::class))(new SendTwoFactorAuthCode($userId));
    }
}
