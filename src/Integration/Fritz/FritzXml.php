<?php

declare(strict_types=1);

namespace App\Integration\Fritz;

use App\Port\Exception\UnexpectedResponseException;

/**
 * Das Lesen einer Antwort der Box.
 *
 * An einer Stelle, damit die Fehlerbehandlung überall dieselbe ist: Eine Antwort, die kein
 * XML ist, ist keine Antwort, die man auslegen sollte — sie ist meistens eine Anmeldeseite
 * oder eine Fehlerseite des Webservers.
 */
final class FritzXml
{
    public static function parse(string $content, string $address): \SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($content);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (false === $document) {
            // Der Inhalt wandert nicht in die Meldung: In einer Anmeldeseite steht
            // unter Umständen mehr, als in einem Protokoll stehen sollte.
            throw new UnexpectedResponseException('Die Antwort der Box war nicht lesbar.', ['address' => $address, 'length' => \strlen($content)]);
        }

        return $document;
    }
}
