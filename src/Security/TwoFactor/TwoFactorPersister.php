<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\SecretCipher;
use Scheb\TwoFactorBundle\Model\PersisterInterface;

/**
 * Die einzige Schreibstelle für die Geheimnisse des zweiten Faktors.
 *
 * Verschlüsselt wird hier und nirgends sonst — dadurch gibt es keinen Weg, ein Geheimnis
 * versehentlich im Klartext abzulegen. Das Bundle nutzt dieselbe Stelle, weil es seinen
 * E-Mail-Code über diese Schnittstelle sichert.
 */
final readonly class TwoFactorPersister implements PersisterInterface
{
    public function __construct(
        private SecretCipher $cipher,
        private UserRepository $users,
    ) {
    }

    public function persist(object $user): void
    {
        if (!$user instanceof User) {
            throw new \LogicException(\sprintf('Der zweite Faktor hängt an einem Konto, nicht an "%s".', $user::class));
        }

        $this->seal($user);
        $this->users->save($user);
    }

    private function seal(User $user): void
    {
        // Ohne Klartext bleibt der Geheimtext stehen: Er fehlt auch dann, wenn sich der
        // Geheimtext nicht lesen ließ. Entfernt wird nur ausdrücklich, über das Konto.
        $totpSecret = $user->getTotpSecret();

        if (null !== $totpSecret) {
            $user->setEncryptedTotpSecret($this->cipher->encrypt($totpSecret));
        }

        $authCode = $user->getEmailAuthCode();

        if (null !== $authCode) {
            $user->setEncryptedEmailAuthCode($this->cipher->encrypt($authCode));
        }
    }
}
