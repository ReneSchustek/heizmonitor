<?php

declare(strict_types=1);

namespace App\Port\Dto;

/**
 * Eine Benachrichtigung, wie sie hinausgehen soll.
 *
 * Der Text ist bereits ausformuliert und übersetzt: Ein Kanal weiß nichts von
 * Übersetzungsschlüsseln, und ein Anbieter soll nicht anfangen, Texte zusammenzusetzen.
 *
 * Adresse und Geheimnis stehen hier und nicht im Anbieter. Ein Haushalt betreibt
 * vielleicht zwei ntfy-Server oder schickt an zwei Webhooks; ein Anbieter mit fest
 * eingebauter Adresse könnte das nicht. Umgekehrt kennt der Anbieter damit keinen
 * Datensatz — er bekommt gereicht, was er zum Senden braucht.
 *
 * Das Geheimnis gehört in keinen Protokolleintrag. Es kommt entschlüsselt hier an und
 * geht in genau eine Kopfzeile; wer diese Klasse ausgibt, gibt einen Schlüssel aus.
 */
final readonly class Notification
{
    /**
     * @param string  $channel   der Weg: `mail`, `webhook`, `ntfy`, `gotify`
     * @param string  $recipient wohin — Adresse, Thema oder leer, je nach Weg
     * @param ?string $endpoint  der Server, den dieser Weg anspricht
     * @param ?string $secret    Schlüssel oder Kennwort im Klartext, nur für den Versand
     */
    public function __construct(
        public string $channel,
        public string $recipient,
        public string $subject,
        public string $body,
        public ?string $endpoint = null,
        #[\SensitiveParameter]
        public ?string $secret = null,
    ) {
    }
}
