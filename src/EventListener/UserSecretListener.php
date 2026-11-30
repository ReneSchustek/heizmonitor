<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Security\SecretCipher;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;

/**
 * Macht die verschlüsselt abgelegten Geheimnisse eines Kontos beim Laden wieder lesbar.
 *
 * Das Gegenstück beim Schreiben ist der `TwoFactorPersister`. Beide Richtungen liegen
 * außerhalb der Entität, weil eine Doctrine-Entität keine Dienste kennt — und der
 * Schlüssel gehört in einen Dienst, nicht in ein Datenobjekt.
 */
#[AsEntityListener(event: Events::postLoad, entity: User::class)]
final readonly class UserSecretListener
{
    public function __construct(
        private SecretCipher $cipher,
        private LoggerInterface $logger,
    ) {
    }

    public function postLoad(User $user): void
    {
        $user->setTotpSecret($this->reveal($user->getEncryptedTotpSecret(), $user));

        $authCode = $this->reveal($user->getEncryptedEmailAuthCode(), $user);

        if (null === $authCode) {
            $user->clearEmailAuthCode();

            return;
        }

        $user->setEmailAuthCode($authCode);
    }

    /**
     * Ein unlesbares Geheimnis wird gemeldet, aber nicht ersetzt: Der zweite Faktor bleibt
     * eingeschaltet und die Anmeldung bricht ab. Würde hier stillschweigend `null`
     * durchgereicht und der Faktor damit übersprungen, hätte ein Wechsel des
     * Anwendungsgeheimnisses den Schutz aller Konten aufgehoben, ohne dass es jemand merkt.
     */
    private function reveal(?string $ciphertext, User $user): ?string
    {
        if (null === $ciphertext) {
            return null;
        }

        $plaintext = $this->cipher->decrypt($ciphertext);

        if (null === $plaintext) {
            $this->logger->error('Ein abgelegtes Geheimnis von Konto {account} lässt sich nicht entschlüsseln.', [
                'account' => $user->getUserIdentifier(),
            ]);
        }

        return $plaintext;
    }
}
