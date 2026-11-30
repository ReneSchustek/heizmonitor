<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\ApiToken;

/**
 * Ein frisch ausgegebenes Token — mit seinem Schlüssel, ein einziges Mal.
 *
 * Der Schlüssel lebt bis zum Ende der Anfrage und keine Sekunde länger. Er wird nicht
 * abgelegt, nicht protokolliert und nicht in die Sitzung gelegt; wer ihn beim Anlegen nicht
 * notiert, legt ein neues Token an. Das ist unbequem und der einzige Weg, bei dem ein
 * gestohlener Datenbestand keine Zugänge enthält.
 */
final readonly class IssuedApiToken
{
    public function __construct(
        public ApiToken $token,
        #[\SensitiveParameter]
        public string $secret,
    ) {
    }
}
