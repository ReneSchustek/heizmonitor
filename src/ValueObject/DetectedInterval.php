<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\DetectionStage;

/**
 * Ein erkanntes Heizintervall — noch ohne Datenbank.
 *
 * Ein laufendes Intervall hat kein Ende. Es wird beim nächsten Lauf fortgeschrieben.
 * Ein erfundenes Ende „bis jetzt" wäre eine Aussage über eine Zeit, die noch nicht vorbei
 * ist.
 *
 * Der Vermerk über die Datenlücke gehört zum Ergebnis. Ein Intervall, das endete, weil
 * die Abfrage ausfiel, ist etwas anderes als eines, das endete, weil der Heizkörper zumachte.
 */
final readonly class DetectedInterval
{
    public function __construct(
        public \DateTimeImmutable $startedAt,
        public ?\DateTimeImmutable $endedAt,
        public DetectionStage $stage,
        public ?float $targetAverage = null,
        public ?float $temperatureStart = null,
        public ?float $temperatureEnd = null,
        public ?float $valveAverage = null,
        public ?float $valveMaximum = null,
        /** Ob das Intervall an einer Datenlücke abbrach statt an einem gemeldeten Ende. */
        public bool $interrupted = false,
    ) {
    }

    public function isRunning(): bool
    {
        return null === $this->endedAt;
    }

    /**
     * Die Dauer in Sekunden. Ein laufendes Intervall hat noch keine — es ist nicht vorbei.
     */
    public function seconds(): ?int
    {
        return null === $this->endedAt ? null : $this->endedAt->getTimestamp() - $this->startedAt->getTimestamp();
    }
}
