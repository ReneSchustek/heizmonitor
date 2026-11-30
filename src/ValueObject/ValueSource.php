<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\ValueOrigin;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Die Herkunft eines angezeigten Werts.
 *
 * Sie hängt am Wert und nicht an einer Tabelle daneben: Ein Wert, der seine Herkunft
 * verlieren kann, verliert sie irgendwann. Eingebettet wandert sie mit jeder Abfrage mit,
 * ohne dass jemand daran denken muss.
 *
 * Ein angezeigter Wert ohne Herkunft ist ein Fehler.
 */
#[ORM\Embeddable]
final readonly class ValueSource
{
    public function __construct(
        #[ORM\Column(length: 20, enumType: ValueOrigin::class)]
        public ValueOrigin $origin,

        /** Woher genau — Gerätename, Dateiname mit Seite, Name des Verfahrens. */
        #[ORM\Column(length: 255)]
        public string $reference,

        /** Wann der Wert entstanden ist, nicht wann er gespeichert wurde. */
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public \DateTimeImmutable $recordedAt,

        /**
         * Der Wert, wie er ursprünglich ankam. Er bleibt stehen, auch wenn jemand
         * korrigiert hat — sonst ließe sich die Korrektur nicht mehr nachvollziehen.
         */
        #[ORM\Column(length: 120, nullable: true)]
        public ?string $originalValue = null,

        #[ORM\Column]
        public bool $corrected = false,
    ) {
    }

    /**
     * Ein korrigierter Wert, der seinen Ursprung mitführt. Der ursprüngliche Wert wird
     * dabei nicht überschrieben, sondern festgehalten.
     */
    public function correctedTo(string $originalValue): self
    {
        return new self(
            $this->origin,
            $this->reference,
            $this->recordedAt,
            $this->originalValue ?? $originalValue,
            true,
        );
    }

    public function isForecast(): bool
    {
        return $this->origin->isForecast();
    }
}
