<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use App\Message\SendTwoFactorAuthCode;
use Scheb\TwoFactorBundle\Mailer\AuthCodeMailerInterface;
use Scheb\TwoFactorBundle\Model\Email\TwoFactorInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Gibt den Versand an die Warteschlange ab, statt ihn während der Anmeldung zu erledigen.
 *
 * Ein Mailserver, der nicht antwortet, hielte sonst das Anmeldeformular so lange fest, bis
 * die Zeitgrenze greift — und der Benutzer säße vor einer Seite, die nichts tut.
 */
final readonly class QueuedAuthCodeMailer implements AuthCodeMailerInterface
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    public function sendAuthCode(TwoFactorInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        $id = $user->getId();

        if (null === $id) {
            return;
        }

        $this->bus->dispatch(new SendTwoFactorAuthCode($id));
    }
}
