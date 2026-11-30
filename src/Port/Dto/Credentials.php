<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Die Zugangsdaten zu einem fremden System, für die Dauer eines Aufrufs.
 *
 * Sie werden aus einer Verbindung gebildet und nicht durchgereicht: Die Anbindung soll
 * keine Entität kennen, und die Entität keinen Hersteller.
 *
 * Sie werden nirgends abgelegt. Sie leben so lange wie der Aufruf, für den sie gesetzt
 * wurden, und stehen in keinem Protokoll.
 */
final readonly class Credentials
{
    public function __construct(
        public string $address,
        public string $username = '',
        #[\SensitiveParameter]
        public string $password = '',
    ) {
    }
}
