<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TemporaryOverride;
use App\Enum\CourseMetric;
use App\Enum\FindingSeverity;
use App\Enum\OverrideKind;
use App\Enum\PeriodPreset;
use App\Enum\QuickStep;
use App\Repository\AnomalyRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\AnalysisPeriods;
use App\Service\BillingOverview;
use App\Service\BillingPeriods;
use App\Service\DashboardOverview;
use App\Service\DashboardPreferences;
use App\Service\ForecastService;
use App\Service\PropertyContext;
use App\Service\RoomOverview;
use App\Service\ScheduleForecast;
use App\Service\SystemHealth;
use App\ValueObject\DashboardHealth;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Startseite.
 *
 * Sie beantwortet vier Fragen: ob etwas nicht stimmt, wie warm es gerade ist, wie sich
 * die Räume über den gewählten Zeitraum verhalten haben — und was das kostet. Die
 * Reihenfolge folgt der Dringlichkeit und nicht dem Aufwand, mit dem eine Zahl entstanden
 * ist.
 *
 * Sie befragt keine Anlage. Angezeigt wird, was aufgezeichnet ist. Ein Abruf an der Box
 * machte die meistbesuchte Seite von deren Erreichbarkeit abhängig — und dann sähe eine
 * ausgeschaltete Box wie ein Fehler der Anwendung aus.
 *
 * Sie rechnet nichts selbst. Kennzahlen, Verläufe und Ausreißer kommen aus denselben
 * Diensten wie in der Auswertung; ein eigener Rechenweg hier ergäbe eine zweite Wahrheit.
 *
 * Auch ein Betrachter darf hier schreiben — aber nur die eigene Ansicht. Welche Reihen
 * und in welcher Reihenfolge die Kacheln stehen, gehört dem Konto und nicht der Anlage; die
 * Regel „Betrachter lesen" betrifft Fachdaten.
 */
final class DashboardController extends AbstractController
{
    use ChecksFormToken;
    use KnowsTheUser;

    #[Route('/', name: 'dashboard', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        RoomOverview $overview,
        SystemHealth $health,
        TemporaryOverrideRepository $overrides,
        HeatingProfileRepository $profiles,
        AnomalyRepository $anomalies,
        BillingPeriods $periods,
        BillingOverview $billing,
        ForecastService $forecasts,
        AnalysisPeriods $ranges,
        DashboardOverview $summary,
        DashboardPreferences $preferences,
        ClockInterface $clock,
        ScheduleForecast $forecast,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('dashboard/index.html.twig', ['property' => null]);
        }

        // Die Auswahl steht in der Adresszeile: Ein Bild, das sich nicht weitergeben lässt,
        // ist die halbe Übersicht. Was sich nicht lesen lässt, führt auf die Vorgabe und
        // nicht auf eine Fehlerseite.
        /** @var array<string, mixed> $query */
        $query = $request->query->all();
        $hasBillingYear = $ranges->hasBillingYear($property);
        $range = $ranges->fromQuery($property, $query, $hasBillingYear);

        // Was gezeichnet wird und in welcher Reihenfolge, entscheidet das Konto. Wer nichts
        // eingestellt hat, bekommt die Vorgabe — und keinen leeren Bildschirm.
        $chosen = $preferences->metricsFor($this->actor(), $property);
        $order = $preferences->orderFor($this->actor(), $property);

        // Ohne erfasste Periode bleibt der Abrechnungsteil leer. Er rechnet nicht ersatzweise
        // über das Kalenderjahr: Eine Periode kann etwa vom 1. Dezember bis zum 30. November
        // laufen, und ein Kalenderjahr wäre dann der falsche Zeitraum.
        $period = $periods->currentForProperty($property);

        $state = $health->of($property);
        // Nur offene ab „auffällig“: Die Startseite soll auf einen Blick zeigen, ob etwas nicht
        // stimmt, und eine vollständige Liste verdeckte genau das.
        $open = $anomalies->findOpenAtLeast($property, [FindingSeverity::Critical, FindingSeverity::Remarkable]);

        return $this->render('dashboard/index.html.twig', [
            'property' => $property,
            'tiles' => $overview->tilesFor($property),
            'state' => $state,
            'health' => DashboardHealth::of($state, \count($open)),
            // Der nächste Schaltpunkt; der Vorschau liegen dieselben Pläne zugrunde wie dem Lauf.
            'nextSwitch' => $forecast->upcoming($property)[0] ?? null,
            // Der Überblick über den gewählten Zeitraum: Kennzahlen, Ausreißer, Verläufe.
            'summary' => $summary->of($property, $range, $chosen, $order),
            'metrics' => CourseMetric::cases(),
            'chosen' => $chosen,
            'range' => $range,
            'presets' => PeriodPreset::selectable($hasBillingYear),
            // Angeboten wird, was es gibt: eine feste Liste von Profilnamen verspräche
            // Schaltflächen ohne Profil dahinter.
            'steps' => QuickStep::cases(),
            'profiles' => $profiles->findFor($property),
            // Die laufende Periode mit dem, was bisher bekannt ist. Verbrauch und Prognose
            // bleiben leer, solange weder Ablesungen noch eine Hochrechnung vorliegen —
            // mit erklärendem Leerzustand statt einer Null.
            'billing' => null === $period ? null : $billing->of($period),
            // Ob es überhaupt Perioden gibt. Ohne diese Unterscheidung stünde unter drei
            // abgeschlossenen Jahren „Noch keine Abrechnungsperiode angelegt".
            'hasPeriods' => $periods->anyForProperty($property),
            // Die Hochrechnung derselben Periode, als Prognose gekennzeichnet. Fehlt ihr die
            // Grundlage, bleibt sie leer — mit erklärendem Leerzustand statt einer Null.
            'forecast' => null === $period ? null : $forecasts->forPeriod($period),
            // Solange ein Urlaub läuft, steht das ganz oben: Es erklärt jede Zahl darunter.
            'vacations' => array_values(array_filter(
                $overrides->findDeviatingFor($property),
                static fn (TemporaryOverride $override): bool => OverrideKind::Vacation === $override->getKind(),
            )),
            'anomalies' => $open,
            'now' => $clock->now(),
        ]);
    }

    /**
     * Welche Reihen gezeichnet werden.
     *
     * Je Konto und nicht für alle. Zwei Personen sehen dieselben Zahlen; dass eine sich
     * die Ventilstellung dazuholt, geht die andere nichts an.
     */
    #[Route('/reihen', name: 'dashboard_metrics', methods: ['POST'])]
    public function chooseMetrics(
        Request $request,
        PropertyContext $context,
        DashboardPreferences $preferences,
    ): Response {
        $this->assertCsrfToken($request, 'dashboard_metrics');

        $property = $context->current();

        if (null !== $property) {
            $preferences->chooseMetrics(
                $this->currentUser(),
                $property,
                CourseMetric::fromValues(array_values(array_filter(
                    $request->request->all('reihe'),
                    static fn (mixed $value): bool => \is_string($value),
                ))),
            );
        }

        // Der Zeitraum kommt als verborgenes Feld mit und führt zurück auf denselben
        // Ausschnitt. Ohne ihn landete jede Auswahl wieder auf der Vorgabe.
        return $this->redirectToRoute('dashboard', array_filter(
            $request->request->all(),
            static fn (string $key): bool => \in_array($key, ['zeitraum', 'von', 'bis'], true),
            \ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * Die Reihenfolge der Kacheln.
     *
     * Gespeichert wird sofort und ohne Nachfrage: Wer sortiert, hat entschieden. Eine
     * Schaltfläche „Reihenfolge speichern" wäre ein zweiter Schritt für eine Handlung, die
     * bereits abgeschlossen aussieht.
     */
    #[Route('/kacheln/reihenfolge', name: 'dashboard_order', methods: ['POST'])]
    public function chooseOrder(
        Request $request,
        PropertyContext $context,
        DashboardPreferences $preferences,
    ): JsonResponse {
        $this->assertCsrfToken($request, 'dashboard_order');

        $property = $context->current();
        $rooms = [];

        foreach ($request->request->all('raum') as $id) {
            if (\is_numeric($id)) {
                $rooms[] = (int) $id;
            }
        }

        if (null !== $property) {
            $preferences->chooseOrder($this->currentUser(), $property, $rooms);
        }

        return new JsonResponse(['sorted' => \count($rooms)]);
    }

    /**
     * Der Ausschnitt mit den Kacheln — für das Aktualisieren ohne Neuladen.
     *
     * Der Server liefert fertiges HTML und keine Daten: Übersetzt und formatiert wird dort,
     * wo die Kataloge und die Zeitzone des Kontos liegen. Eine zweite Formatierung im
     * Browser wäre eine zweite Wahrheit.
     */
    #[Route('/kacheln', name: 'dashboard_tiles', methods: ['GET'])]
    public function tiles(PropertyContext $context, RoomOverview $overview): Response
    {
        $property = $context->current();

        return $this->render('dashboard/_tiles.html.twig', [
            'tiles' => null === $property ? [] : $overview->tilesFor($property),
        ]);
    }
}
