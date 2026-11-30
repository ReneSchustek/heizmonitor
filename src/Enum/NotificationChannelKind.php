<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Wege, auf denen eine Benachrichtigung hinausgeht.
 *
 * Alle vier lassen sich kostenfrei betreiben. ntfy und Gotify laufen auf einem eigenen
 * Rechner, E-Mail und Webhook brauchen ohnehin nichts. Ein Weg, der ein Abonnement
 * voraussetzt, gehört nicht in eine Anwendung, die ein Haushalt selbst betreibt.
 *
 * Der Name ist ein Weg, kein Anbieter. Was hinter `mail` steht — ein eigener Server oder
 * ein Dienst —, entscheidet die Zustelladresse und nicht diese Aufzählung.
 */
enum NotificationChannelKind: string
{
    case Mail = 'mail';
    case Webhook = 'webhook';
    case Ntfy = 'ntfy';
    case Gotify = 'gotify';

    public function label(): string
    {
        return 'notification.channel.kinds.'.$this->value;
    }

    public function help(): string
    {
        return 'notification.channel.help.'.$this->value;
    }

    /**
     * Ob dieser Weg eine eigene Adresse braucht.
     *
     * E-Mail nimmt sie aus der Zustelladresse; die übrigen sprechen einen Server an, den
     * niemand erraten kann.
     */
    public function needsEndpoint(): bool
    {
        return self::Mail !== $this;
    }

    /**
     * Ob dieser Weg ein Geheimnis braucht.
     *
     * Beim Webhook ist es freiwillig — nicht jede Gegenstelle prüft eines. Bei Gotify ist es
     * der Anwendungsschlüssel und ohne ihn geht nichts.
     */
    public function needsSecret(): bool
    {
        return self::Gotify === $this;
    }

    /**
     * Was in das Empfängerfeld gehört — eine Adresse, ein Thema, ein leeres Feld.
     */
    public function recipientLabel(): string
    {
        return 'notification.channel.recipient.'.$this->value;
    }
}
