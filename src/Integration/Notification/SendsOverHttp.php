<?php

declare(strict_types=1);

namespace App\Integration\Notification;

use App\Port\Exception\AuthenticationFailedException;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Was die drei Wege über HTTP gemeinsam haben.
 *
 * Die Unterscheidung der Fehler trägt den Wiederholungslauf. Ein Netzfehler und eine
 * Zeitüberschreitung lohnen einen zweiten Versuch, ein abgelehnter Schlüssel nicht — und
 * nach genug Versuchen sperrt die Gegenstelle.
 *
 * Keine Antwort und kein Fehler nennt den Schlüssel. Sie landen im Protokoll und in der
 * Oberfläche.
 */
trait SendsOverHttp
{
    /**
     * Schickt die Nachricht und übersetzt jeden Fehlschlag in eine Ausnahme des Ports.
     *
     * @param array<string, mixed> $options
     */
    private function post(HttpClientInterface $client, string $url, array $options, string $channel): void
    {
        try {
            // Keine Weiterleitung: Sie trüge Schlüssel und Inhalt an eine Adresse, die niemand
            // eingetragen hat.
            $status = $client->request('POST', $url, $options + ['timeout' => $this->timeout(), 'max_redirects' => 0])->getStatusCode();
        } catch (TimeoutExceptionInterface $timeout) {
            throw new NotReachableException('Die Gegenstelle hat nicht rechtzeitig geantwortet.', ['channel' => $channel, 'timeout' => $this->timeout()], $timeout);
        } catch (TransportExceptionInterface $failure) {
            throw new NotReachableException('Die Gegenstelle war nicht zu erreichen.', ['channel' => $channel], $failure);
        }

        $this->assertAccepted($status, $channel);
    }

    /**
     * Wandelt einen abgelehnten Versand in die Ausnahme, die zu ihm passt.
     */
    private function assertAccepted(int $status, string $channel): void
    {
        if ($status >= 200 && $status < 300) {
            return;
        }

        if (401 === $status || 403 === $status) {
            throw new AuthenticationFailedException('Die Gegenstelle hat den Schlüssel abgelehnt.', ['channel' => $channel, 'status' => $status]);
        }

        // Eine Drosselung vergeht wie eine Störung. Als endgültig gewertet gäbe der Lauf einen
        // Weg auf, der wenig später wieder annähme.
        if ($status >= 500 || 429 === $status) {
            throw new NotReachableException('Die Gegenstelle meldet eine Störung.', ['channel' => $channel, 'status' => $status]);
        }

        throw new UnexpectedResponseException('Die Gegenstelle hat die Nachricht nicht angenommen.', ['channel' => $channel, 'status' => $status]);
    }

    /**
     * Die Adresse ohne abschließenden Schrägstrich — zwei hintereinander sind kein Pfad.
     */
    private function baseOf(?string $endpoint, string $channel): string
    {
        $base = rtrim(trim((string) $endpoint), '/');

        if ('' === $base) {
            throw new UnexpectedResponseException('Für diesen Weg ist keine Adresse hinterlegt.', ['channel' => $channel]);
        }

        return $base;
    }

    abstract public function timeout(): int;
}
