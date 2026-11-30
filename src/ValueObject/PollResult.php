<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeConnection;

/**
 * Was eine Abfrage ergeben hat.
 *
 * Ein Teilfehler wird als Teilfehler gemeldet. „Vier erfolgreich, eine gescheitert" ist
 * die Auskunft; eine pauschale Erfolgsmeldung verschwiege genau die Verbindung, um die
 * sich jemand kümmern muss.
 */
final readonly class PollResult
{
    private function __construct(
        public SmartHomeConnection $connection,
        public bool $successful,
        public int $devices = 0,
        public int $written = 0,
        public ?string $problem = null,
    ) {
    }

    public static function done(SmartHomeConnection $connection, int $devices, int $written): self
    {
        return new self($connection, true, $devices, $written);
    }

    public static function failed(SmartHomeConnection $connection, string $problem): self
    {
        return new self($connection, false, problem: $problem);
    }

    /**
     * Übersprungen, weil ein anderer Arbeiter dieselbe Anlage gerade befragt. Das ist kein
     * Fehlschlag: Die Werte entstehen, nur eben im anderen Prozess.
     */
    public static function skipped(SmartHomeConnection $connection, string $problem): self
    {
        return new self($connection, true, problem: $problem);
    }
}
