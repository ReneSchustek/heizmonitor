<?php

declare(strict_types=1);

namespace App\ValueObject;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Die verdichteten Kennzahlen eines Zeitraums.
 *
 * Sie stehen als eingebettetes Objekt und nicht zweimal ausgeschrieben: Tages- und
 * Monatswerte tragen dieselben Größen, und zwei Kopien liefen nach der ersten Änderung
 * auseinander.
 *
 * Die Zahl der Messpunkte gehört zwingend dazu. Ein Tagesmittel aus zwölf Punkten ist
 * etwas anderes als eines aus 288; ohne die Zahl sieht man den Unterschied nie. Deshalb ist
 * sie die einzige Größe ohne `null`.
 *
 * Was nicht gemessen wurde, bleibt leer. Ein Gerät ohne Ventilrückmeldung hat keine
 * mittlere Ventilöffnung — und keine Null, die eine behauptete.
 */
#[ORM\Embeddable]
final readonly class StatisticValues
{
    public function __construct(
        /** Wie viele Messpunkte in diese Zahlen eingegangen sind. */
        #[ORM\Column]
        public int $samples = 0,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $temperatureAverage = null,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $temperatureMinimum = null,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $temperatureMaximum = null,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $temperatureMedian = null,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $targetAverage = null,

        #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
        public ?string $valveAverage = null,

        /** Minuten, in denen es wärmer war als eingestellt. */
        #[ORM\Column]
        public int $minutesAboveTarget = 0,

        /** Minuten, in denen es kühler war als eingestellt. */
        #[ORM\Column]
        public int $minutesBelowTarget = 0,
    ) {
    }

    public function temperature(): ?float
    {
        return null === $this->temperatureAverage ? null : (float) $this->temperatureAverage;
    }

    public function median(): ?float
    {
        return null === $this->temperatureMedian ? null : (float) $this->temperatureMedian;
    }

    public function target(): ?float
    {
        return null === $this->targetAverage ? null : (float) $this->targetAverage;
    }

    public function valve(): ?float
    {
        return null === $this->valveAverage ? null : (float) $this->valveAverage;
    }
}
