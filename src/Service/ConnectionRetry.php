<?php

declare(strict_types=1);

namespace App\Service;

use App\Port\Dto\ConnectionCheck;
use Symfony\Component\Clock\ClockInterface;

/**
 * Wiederholt einen Zugriff, der wiederholbar gescheitert ist.
 *
 * Nur bei wiederholbaren Fehlern, und mit wachsender Verzögerung. Ein abgelehntes
 * Kennwort wird beim zweiten Versuch nicht richtig — es sofort erneut zu schicken, sperrt
 * nur die Anmeldung an der Anlage. Eine überlastete Anlage dagegen antwortet nach ein paar
 * Sekunden wieder; wer sie ohne Pause bedrängt, verlängert genau den Zustand, der stört.
 *
 * Die Zahlen kommen von außen: Diese Klasse kennt die Regel, nicht den Katalog, in dem sie
 * eingestellt wird.
 */
final readonly class ConnectionRetry
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    /**
     * Führt den Zugriff aus und wiederholt ihn, solange es Aussicht hat.
     *
     * @param callable(): ConnectionCheck $attempt
     * @param int                         $retries wie viele Wiederholungen über den ersten
     *                                             Versuch hinaus erlaubt sind
     * @param int                         $delay   Sekunden bis zur ersten Wiederholung
     */
    public function run(callable $attempt, int $retries, int $delay): ConnectionCheck
    {
        $allowed = max(0, $retries);
        $wait = max(1, $delay);

        $check = $attempt();

        for ($retry = 1; $retry <= $allowed; ++$retry) {
            if ($check->successful || !$check->retryable) {
                return $check;
            }

            // Verdoppelte Wartezeit: Nach dem zweiten Fehlschlag ist die Ursache eher eine
            // dauerhafte als eine vorübergehende, und dann hilft ein schnellerer Versuch
            // niemandem.
            $this->clock->sleep($wait * 2 ** ($retry - 1));

            $check = $attempt();
        }

        return $check;
    }
}
