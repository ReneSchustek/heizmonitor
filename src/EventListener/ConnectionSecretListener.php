<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\SmartHomeConnection;
use App\Security\SecretCipher;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;

/**
 * Macht das Kennwort einer Verbindung beim Laden wieder lesbar.
 *
 * Das Gegenstück beim Schreiben ist `ConnectionSecrets`. Beide Richtungen liegen außerhalb
 * der Entität, weil eine Doctrine-Entität keine Dienste kennt — und der Schlüssel gehört in
 * einen Dienst, nicht in ein Datenobjekt.
 */
#[AsEntityListener(event: Events::postLoad, entity: SmartHomeConnection::class)]
final readonly class ConnectionSecretListener
{
    public function __construct(
        private SecretCipher $cipher,
        private LoggerInterface $logger,
    ) {
    }

    public function postLoad(SmartHomeConnection $connection): void
    {
        $ciphertext = $connection->getEncryptedPassword();

        if (null === $ciphertext) {
            return;
        }

        $plaintext = $this->cipher->decrypt($ciphertext);

        if (null === $plaintext) {
            // Ein unlesbares Kennwort wird gemeldet und nicht ersetzt: Die Verbindung
            // scheitert dann an der Anmeldung, statt stillschweigend ohne Kennwort zu
            // arbeiten und die Box mit Fehlversuchen zu belasten.
            $this->logger->error('Das Kennwort der Verbindung {connection} lässt sich nicht entschlüsseln.', [
                'connection' => $connection->getName(),
            ]);
        }

        $connection->setPassword($plaintext);
    }
}
