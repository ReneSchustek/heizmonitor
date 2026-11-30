<?php

declare(strict_types=1);

namespace App\Security\Passkey;

use App\Entity\User;
use App\Repository\UserRepository;
use Webauthn\Bundle\Repository\PublicKeyCredentialUserEntityRepositoryInterface;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Übersetzt zwischen einem Konto der Anwendung und dem Kontobegriff des Standards.
 *
 * Als Kennung dient die Nummer des Kontos, nicht die E-Mail-Adresse. Die Kennung wandert
 * auf das Gerät und bleibt dort — eine Adresse gehörte dort nicht hin, und ein Wechsel der
 * Adresse machte alle Passkeys des Kontos unbrauchbar.
 */
final readonly class PasskeyUserEntityRepository implements PublicKeyCredentialUserEntityRepositoryInterface
{
    public function __construct(
        private UserRepository $users,
    ) {
    }

    public function findOneByUsername(string $username): ?PublicKeyCredentialUserEntity
    {
        $user = $this->users->findOneByEmail($username);

        return null === $user ? null : $this->describe($user);
    }

    public function findOneByUserHandle(string $userHandle): ?PublicKeyCredentialUserEntity
    {
        if (!ctype_digit($userHandle)) {
            return null;
        }

        $user = $this->users->find((int) $userHandle);

        return null === $user ? null : $this->describe($user);
    }

    private function describe(User $user): PublicKeyCredentialUserEntity
    {
        $id = $user->getId();
        \assert(null !== $id);

        return PublicKeyCredentialUserEntity::create($user->getEmail(), (string) $id, $user->getDisplayName());
    }
}
