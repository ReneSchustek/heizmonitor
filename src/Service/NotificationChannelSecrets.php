<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\NotificationChannel;
use App\Repository\NotificationChannelRepository;
use App\Security\SecretCipher;

/**
 * Die einzige Schreibstelle für das Geheimnis eines Versandwegs.
 *
 * Verschlüsselt wird hier und nirgends sonst — dadurch gibt es keinen Weg, einen Schlüssel
 * versehentlich im Klartext abzulegen. Ein leeres Feld lässt das hinterlegte Geheimnis
 * stehen: Sonst löschte jedes Speichern der übrigen Angaben den Schlüssel.
 */
final readonly class NotificationChannelSecrets
{
    public function __construct(
        private SecretCipher $cipher,
        private NotificationChannelRepository $channels,
    ) {
    }

    public function save(NotificationChannel $channel): void
    {
        $secret = $channel->getSecret();

        if (null !== $secret) {
            $channel->setEncryptedSecret($this->cipher->encrypt($secret));
        }

        $this->channels->save($channel);
    }

    /**
     * Entfernt das hinterlegte Geheimnis.
     */
    public function forget(NotificationChannel $channel): void
    {
        $channel->setEncryptedSecret(null);
        $this->channels->save($channel);
    }

    /**
     * Das Geheimnis im Klartext — nur für den Augenblick des Versands.
     *
     * Gibt `null` zurück, wenn keines hinterlegt ist oder es zu einem anderen
     * Anwendungsgeheimnis gehört. Beides ist ein Betriebszustand und kein Programmfehler.
     */
    public function reveal(NotificationChannel $channel): ?string
    {
        $ciphertext = $channel->getEncryptedSecret();

        return null === $ciphertext ? null : $this->cipher->decrypt($ciphertext);
    }
}
