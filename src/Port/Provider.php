<?php

declare(strict_types=1);

namespace App\Port;

/**
 * Was jede Anbindung an die Außenwelt gemeinsam hat.
 *
 * Das Zeitlimit steht im Vertrag und nicht in der Umsetzung. Ein Anbieter ohne Limit
 * lässt sich gar nicht erst schreiben — die Schnittstelle verlangt es. Ein Aufruf ohne
 * Grenze bindet einen Arbeiter, bis jemand ihn abschießt, und ein Zeitplan, dessen
 * Vorgänger noch läuft, staut sich auf.
 */
interface Provider
{
    /**
     * Der Name für Protokoll und Oberfläche. Kurz, stabil, ohne Fassungsnummer.
     */
    public function name(): string;

    /**
     * Das Zeitlimit eines einzelnen Aufrufs in Sekunden.
     *
     * Eine Anbindung wendet es selbst an, wo sie den Aufruf führt. Der Mailversand und die
     * Auswerter tun das nicht, dort bestimmen Mailer und die Grenzen der Dokumente die Dauer.
     */
    public function timeout(): int;
}
