<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeConnection;
use App\Repository\SmartHomeConnectionRepository;
use App\Security\SecretCipher;

/**
 * Die einzige Schreibstelle für das Kennwort einer Verbindung.
 *
 * Verschlüsselt wird hier und nirgends sonst — dadurch gibt es keinen Weg, ein Kennwort
 * versehentlich im Klartext abzulegen.
 */
final readonly class ConnectionSecrets
{
    public function __construct(
        private SecretCipher $cipher,
        private SmartHomeConnectionRepository $connections,
    ) {
    }

    public function save(SmartHomeConnection $connection): void
    {
        $password = $connection->getPassword();
        $connection->setEncryptedPassword(null === $password ? null : $this->cipher->encrypt($password));

        $this->connections->save($connection);
    }
}
