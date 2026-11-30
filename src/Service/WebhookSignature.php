<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Die Signatur, mit der ein Empfänger die Herkunft eines Aufrufs prüfen kann.
 *
 * Ohne sie ist ein Webhook eine Behauptung. Jeder, der die Adresse kennt, könnte einen
 * Aufruf schicken — und der Empfänger würde ihn für einen der Anwendung halten. Mit der
 * Signatur prüft er es nach, ohne mit der Anwendung zu sprechen.
 *
 * Signiert wird über Zeitpunkt und Körper zusammen. Nur über den Körper signiert ließe
 * sich ein alter, mitgeschnittener Aufruf beliebig oft wiederholen; der Zeitpunkt macht ihn
 * für den Empfänger als alt erkennbar.
 *
 * Das Verfahren ist offen und von Hand nachrechenbar:
 * `HMAC-SHA256(Geheimnis, "<Zeitpunkt>.<Körper>")`, hexadezimal, im Kopf als
 * `t=<Zeitpunkt>,v1=<Signatur>`. Ein Verfahren, das sich nicht nachrechnen lässt, kann der
 * Empfänger auch nicht prüfen.
 */
final readonly class WebhookSignature
{
    /** Der Kopf, in dem die Signatur steht. */
    public const string HEADER = 'X-Heizmonitor-Signature';

    /** Der Kopf, in dem das Ereignis steht — vor dem Lesen des Körpers. */
    public const string EVENT_HEADER = 'X-Heizmonitor-Event';

    /** Die Fassung des Verfahrens. Eine zweite bekäme `v2` und liefe daneben. */
    private const string VERSION = 'v1';

    /**
     * Die Signatur über einen Körper zu einem Zeitpunkt.
     */
    public function sign(#[\SensitiveParameter] string $secret, string $body, \DateTimeImmutable $moment): string
    {
        $timestamp = $moment->getTimestamp();

        return \sprintf('t=%d,%s=%s', $timestamp, self::VERSION, $this->digest($secret, $body, $timestamp));
    }

    /**
     * Der reine Abdruck — für den Empfänger und für die Prüfung.
     */
    public function digest(#[\SensitiveParameter] string $secret, string $body, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
