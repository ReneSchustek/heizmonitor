<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Trägt nur die Kennung des Kontos, nie den Code selbst.
 *
 * Die Warteschlange liegt in der Datenbank. Stünde der Code in der Nachricht, läge er dort
 * im Klartext — genau das, was die verschlüsselte Ablage verhindern soll.
 */
final readonly class SendTwoFactorAuthCode
{
    public function __construct(
        public int $userId,
    ) {
    }
}
