<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\Room;
use App\Enum\SimulationHorizon;
use App\Form\SimulationType;
use App\Service\BillingPeriods;
use App\Service\PropertyContext;
use App\Service\SimulationService;
use App\ValueObject\LocalMidnight;
use App\ValueObject\SimulationRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Heizkosten-Simulation: was ein anderer Sollwert an Heizdauer ausmachen dürfte.
 *
 * Es wird nichts abgelegt und nichts gesteuert. Die Seite antwortet auf eine Frage und
 * vergisst die Antwort danach. Eine gespeicherte Simulation fände über kurz oder lang den
 * Weg in eine Auswertung und stünde dort neben gemessenen Zahlen.
 *
 * Jede Zahl trägt ihre Kennzeichnung unmittelbar am Wert. Nicht als Fußnote: Eine
 * Fußnote reist nicht mit, wenn jemand eine Zeile in ein Schreiben kopiert.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/simulation')]
final class SimulationController extends AbstractController
{
    /**
     * Der Vorgabezeitraum in Tagen vorwärts, wenn keiner gewählt ist: ein Monat.
     *
     * Vorgabe, einstellbar.
     */
    private const int DEFAULT_DAYS = 30;

    #[Route('', name: 'simulation', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        PropertyContext $context,
        BillingPeriods $periods,
        SimulationService $simulations,
        ClockInterface $clock,
    ): Response {
        $property = $context->current();

        if (!$property instanceof Property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'simulation.title']);
        }

        $period = $periods->currentForProperty($property);
        $form = $this->createForm(SimulationType::class, null, [
            'property' => $property,
            'hasBillingPeriod' => $period instanceof BillingPeriod,
        ]);
        $form->handleRequest($request);

        $asked = $form->isSubmitted() && $form->isValid() ? $this->requestFrom($form, $property, $period, $clock) : null;

        return $this->render('simulation/index.html.twig', [
            'property' => $property,
            'form' => $form,
            'result' => $asked instanceof SimulationRequest ? $simulations->simulate($asked) : null,
        ]);
    }

    /**
     * Die Frage, wie sie aus dem Formular kommt.
     *
     * @param FormInterface<null> $form
     */
    private function requestFrom(FormInterface $form, Property $property, ?BillingPeriod $period, ClockInterface $clock): SimulationRequest
    {
        $zone = $property->getTimezone();
        $today = $clock->now()->setTimezone(new \DateTimeZone($zone))->setTime(0, 0);
        [$from, $until] = $this->rangeOf($form, $today, $period, $zone);

        $outside = $form->get('temperatur')->getData();

        return new SimulationRequest(
            $this->rooms($form),
            (float) $form->get('sollwert')->getData(),
            $from,
            $until,
            is_numeric($outside) ? (float) $outside : null,
        );
    }

    /**
     * Die gewählten Räume in der Reihenfolge des Formulars.
     *
     * @param FormInterface<null> $form
     *
     * @return list<Room>
     */
    private function rooms(FormInterface $form): array
    {
        $chosen = $form->get('zimmer')->getData();
        $rooms = [];

        foreach (is_iterable($chosen) ? $chosen : [] as $room) {
            if ($room instanceof Room) {
                $rooms[] = $room;
            }
        }

        return $rooms;
    }

    /**
     * Beginn und — ausschließendes — Ende des simulierten Zeitraums.
     *
     * Simuliert wird nach vorn. Ein Zeitraum, der ganz in der Vergangenheit liegt, ist
     * keine Simulation, sondern eine Auswertung; die gibt es an anderer Stelle und mit
     * gemessenen Zahlen.
     *
     * @param FormInterface<null> $form
     *
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    private function rangeOf(FormInterface $form, \DateTimeImmutable $today, ?BillingPeriod $period, string $zone): array
    {
        $horizon = $form->get('zeitraum')->getData();
        $default = [$today, $today->modify(\sprintf('+%d days', self::DEFAULT_DAYS))];

        if (SimulationHorizon::UntilPeriodEnd === $horizon && $period instanceof BillingPeriod) {
            // In die Zeitzone des Objekts gehoben: Eine Periode nennt Tage ohne Zeitzone, und
            // der Versatz allein reichte für einen weiteren angefangenen Tag im Ergebnis.
            $end = LocalMidnight::of($period->endOfRange(), $zone);

            return $end > $today ? [$today, $end] : $default;
        }

        if (SimulationHorizon::Custom !== $horizon) {
            return $default;
        }

        $from = $form->get('von')->getData();
        $until = $form->get('bis')->getData();

        if (!$from instanceof \DateTimeImmutable || !$until instanceof \DateTimeImmutable) {
            return $default;
        }

        // Nach außen ist das Ende einschließend: Wer „bis 31.03." wählt, meint den 31. März
        // mit. Innen bleibt es ausschließend — und beide Tage zählen in der Zeitzone des
        // Objekts, sonst geriete ein angefangener Tag zusätzlich in die Rechnung.
        $start = LocalMidnight::of($from, $zone);
        $exclusive = LocalMidnight::of($until, $zone)->modify('+1 day');

        return $exclusive > $start ? [$start, $exclusive] : $default;
    }
}
