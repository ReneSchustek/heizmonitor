<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;

/**
 * Das angemeldete Konto — an einer Stelle statt in jedem Controller.
 *
 * Zwei Fragen, zwei Antworten. Hinter einer Seite, die nur angemeldet erreichbar ist,
 * steht sicher jemand: `currentUser()` gibt ihn zurück und bricht ab, wenn nicht. Eine
 * Aktion dagegen kann auch von der Anwendung selbst ausgehen — ein Zeitplan hat keinen
 * Urheber; dafür gibt es `actor()`.
 *
 * Beides steht an einer Stelle, weil es vier Controller brauchen. Stünde es in jedem
 * wortgleich, wäre eine dieser Kopien irgendwann die eine, die den Fall „niemand
 * angemeldet" anders beantwortet.
 */
trait KnowsTheUser
{
    /**
     * Wer die Aktion ausgelöst hat. Leer heißt: die Anwendung selbst.
     */
    private function actor(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * Das angemeldete Konto. Ohne Anmeldung kommt niemand hierher — die Zugriffsregel
     * greift vorher.
     */
    private function currentUser(): User
    {
        $user = $this->getUser();
        \assert($user instanceof User);

        return $user;
    }
}
