<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DashboardPreference;
use App\Entity\Property;
use App\Entity\User;
use App\Enum\CourseMetric;
use App\Repository\DashboardPreferenceRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Was ein Konto an seiner Übersicht eingestellt hat — und was gilt, wenn es nichts
 * eingestellt hat.
 *
 * Die Vorgabe steht hier und nicht in der Vorlage. Sonst beantwortete jede Stelle die
 * Frage „was zeige ich ohne Einstellung" für sich, und zwei Ansichten zeigten
 * Verschiedenes.
 *
 * Eine gespeicherte Reihenfolge ist kein Filter. Ein Raum, den sie nicht kennt — weil
 * er später angelegt wurde —, steht hinten und verschwindet nicht. Eine Einstellung, die
 * einen Raum unsichtbar macht, wäre die schlimmste Art von Fehler: Niemand vermisst, was
 * er nicht sieht.
 */
final readonly class DashboardPreferences
{
    public function __construct(
        private DashboardPreferenceRepository $preferences,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Die gewählten Größen — oder die Vorgabe.
     *
     * @return list<CourseMetric>
     */
    public function metricsFor(?User $user, Property $property): array
    {
        $stored = null === $user ? null : $this->preferences->findFor($user, $property);

        return null === $stored || [] === $stored->getMetrics()
            ? CourseMetric::standard()
            : CourseMetric::fromValues($stored->getMetrics());
    }

    /**
     * Die gewählte Reihenfolge der Räume als Kennungen — leer, solange niemand geordnet hat.
     *
     * Sie wird nicht gegen den Bestand geprüft. Ein Raum, den es nicht mehr gibt, fällt
     * beim Anwenden von selbst heraus; einer, der neu dazukam, wird hinten angehängt. Beides
     * entscheidet die Stelle, die zeichnet — hier steht nur, was jemand gewählt hat.
     *
     * @return list<int>
     */
    public function orderFor(?User $user, Property $property): array
    {
        $stored = null === $user ? null : $this->preferences->findFor($user, $property);

        return null === $stored ? [] : $stored->getRoomOrder();
    }

    /**
     * @param list<CourseMetric> $metrics
     */
    public function chooseMetrics(User $user, Property $property, array $metrics): void
    {
        $preference = $this->existing($user, $property);
        $preference->setMetrics(
            array_map(static fn (CourseMetric $metric): string => $metric->value, $metrics),
            $this->clock->now(),
        );

        $this->preferences->save($preference);
    }

    /**
     * @param list<int> $roomIds
     */
    public function chooseOrder(User $user, Property $property, array $roomIds): void
    {
        $preference = $this->existing($user, $property);
        $preference->setRoomOrder($roomIds, $this->clock->now());

        $this->preferences->save($preference);
    }

    private function existing(User $user, Property $property): DashboardPreference
    {
        return $this->preferences->findFor($user, $property)
            ?? new DashboardPreference($user, $property, $this->clock->now());
    }
}
