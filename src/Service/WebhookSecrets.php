<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Webhook;
use App\Repository\WebhookRepository;
use App\Security\SecretCipher;

/**
 * Die einzige Schreibstelle für das Geheimnis eines Ziels.
 *
 * Verschlüsselt wird hier und nirgends sonst — dadurch gibt es keinen Weg, ein Geheimnis
 * versehentlich im Klartext abzulegen. Ein leeres Feld lässt das hinterlegte stehen: Sonst
 * löschte jedes Speichern der übrigen Angaben die Signatur, und die Aufrufe kämen beim
 * Empfänger als ungeprüft an.
 */
final readonly class WebhookSecrets
{
    public function __construct(
        private SecretCipher $cipher,
        private WebhookRepository $webhooks,
    ) {
    }

    /**
     * Legt das Ziel ab und verschlüsselt dabei ein neu eingetragenes Geheimnis.
     */
    public function save(Webhook $webhook, #[\SensitiveParameter] ?string $secret): void
    {
        if (null !== $secret && '' !== $secret) {
            $webhook->setEncryptedSecret($this->cipher->encrypt($secret));
        }

        $this->webhooks->save($webhook);
    }

    public function forget(Webhook $webhook): void
    {
        $webhook->setEncryptedSecret(null);
        $this->webhooks->save($webhook);
    }

    /**
     * Das Geheimnis im Klartext — nur für den Augenblick des Signierens.
     *
     * Gibt `null` zurück, wenn keines hinterlegt ist oder es zu einem anderen
     * Anwendungsgeheimnis gehört. Beides ist ein Betriebszustand und kein Programmfehler:
     * Der Aufruf geht dann ohne Signatur hinaus, und der Empfänger sieht das.
     */
    public function reveal(Webhook $webhook): ?string
    {
        $ciphertext = $webhook->getEncryptedSecret();

        return null === $ciphertext ? null : $this->cipher->decrypt($ciphertext);
    }
}
