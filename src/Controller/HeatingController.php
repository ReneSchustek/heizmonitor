<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\HeatingIntervalRepository;
use App\Service\HeatingDetector;
use App\Service\HeatingOverview;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Die Heizzeiten eines Tages.
 *
 * Abgeleitet und als solches gekennzeichnet. Jedes Intervall nennt die Stufe, auf die
 * sich die Erkennung gestützt hat. Ein Intervall aus dem Vergleich von Ist und Soll ist
 * eine begründete Annahme, keines aus einer Zustandsmeldung — wer beide gleich liest,
 * vergleicht später Ungleiches.
 */
final class HeatingController extends AbstractController
{
    #[Route('/heizzeiten', name: 'heating', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        HeatingOverview $overview,
        HeatingIntervalRepository $intervals,
        ClockInterface $clock,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'heating.title']);
        }

        $day = $this->dayFrom($request->query->get('tag'), $property->getTimezone(), $clock);

        return $this->render('heating/index.html.twig', [
            'property' => $property,
            'day' => $day,
            'previous' => $day->modify('-1 day'),
            'next' => $day->modify('+1 day'),
            'days' => $overview->of($property, $day),
            // Wer nach einer Änderung am Verfahren nicht neu rechnet, vergleicht
            // Intervalle aus zwei Verfahren miteinander, ohne es zu sehen.
            'outdated' => array_values(array_filter(
                $intervals->algorithmsOf($property),
                static fn (string $algorithm): bool => HeatingDetector::VERSION !== $algorithm,
            )),
        ]);
    }

    /**
     * Der gewählte Tag aus der Adresse, sonst heute in der Zeitzone des Objekts.
     *
     * Ein unbrauchbarer Wert führt auf heute und nicht auf eine Fehlerseite: Eine Adresse
     * aus einem alten Lesezeichen soll etwas zeigen.
     */
    private function dayFrom(mixed $value, string $timezone, ClockInterface $clock): \DateTimeImmutable
    {
        $zone = new \DateTimeZone($timezone);
        $chosen = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone) : false;

        return false === $chosen ? $clock->now()->setTimezone($zone)->setTime(0, 0) : $chosen;
    }
}
