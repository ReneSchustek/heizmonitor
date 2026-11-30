<?php

declare(strict_types=1);

namespace App\Monolog;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Nimmt Geheimnisse aus jedem Protokolleintrag heraus, bevor er geschrieben wird.
 *
 * Warum das nicht der Aufrufstelle überlassen bleibt: Ein Protokoll, in dem Kennwörter
 * stehen, ist ein zweiter Ort, an dem sie stehen — und der wird selten so gut bewacht wie
 * der erste. Darauf zu vertrauen, dass jede der vielen Protokollzeilen im Bestand das
 * berücksichtigt, hieße, sich auf die aufmerksamste Zeile zu verlassen und nicht auf die
 * unaufmerksamste.
 *
 * Erkannt wird am Namen des Feldes, nicht am Wert: Ein Wert lässt sich nicht ansehen, ob
 * er geheim ist, ein Feldname schon.
 */
#[AsMonologProcessor]
final readonly class SecretScrubbingProcessor
{
    /** Was anstelle des Werts im Protokoll steht. */
    private const string REMOVED = '[entfernt]';

    /**
     * Bestandteile eines Feldnamens, die ihn zum Geheimnis machen. Absichtlich als
     * Teilzeichenketten: `password`, `newPassword` und `password_hash` sollen alle greifen.
     */
    private const array SECRET_PARTS = [
        'password',
        'kennwort',
        'secret',
        'token',
        'apikey',
        'api_key',
        'credential',
        'private_key',
        'auth_code',
        'backup_code',
        'totp',
        'passphrase',
    ];

    /**
     * Wie tief in verschachtelte Angaben hinein gesucht wird; tiefer liegende werden entfernt.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int MAXIMUM_DEPTH = 5;

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->scrub($record->context, 0),
            extra: $this->scrub($record->extra, 0),
        );
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function scrub(array $values, int $depth): array
    {
        // Was so tief liegt, wird nicht mehr gelesen und deshalb auch nicht mehr durchgereicht.
        if ($depth >= self::MAXIMUM_DEPTH) {
            return [self::REMOVED];
        }

        $scrubbed = [];

        foreach ($values as $key => $value) {
            $scrubbed[$key] = match (true) {
                self::isSecret((string) $key) => self::REMOVED,
                \is_array($value) => $this->scrub($value, $depth + 1),
                default => $value,
            };
        }

        return $scrubbed;
    }

    private static function isSecret(string $key): bool
    {
        $key = mb_strtolower($key);

        foreach (self::SECRET_PARTS as $part) {
            if (str_contains($key, $part)) {
                return true;
            }
        }

        return false;
    }
}
