<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Room;
use App\Enum\PeriodPreset;
use App\Repository\HeatingIntervalRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\OverrideDeviceRepository;
use App\Service\AnalysisPeriods;
use App\Service\PropertyContext;
use App\Service\RoomAnalysis;
use App\Service\RoomBilling;
use App\Service\RoomDetail;
use App\Service\RoomOverview;
use App\Service\RoomSeries;
use App\Service\ScheduleForecast;
use App\Service\WeatherService;
use App\ValueObject\RoomComparison;
use App\ValueObject\RoomMetrics;
use App\ValueObject\RoomTile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ein Raum in drei Seiten: Zustand, Verlauf, Abrechnung.
 *
 * Drei Fragen, drei Seiten. „Wie ist es gerade?", „Wie war es?" und „Was rechnet der
 * Abrechner ab?" sind drei Anliegen. Untereinander auf einer Seite müsste man scrollen, um
 * die Zeitraumwahl zu finden, und die Zeitraumwahl lüde auch den Zustand und die Abrechnung
 * neu, obwohl sie beide nichts angeht.
 *
 * Der Verlauf ist der Kern. Ist, Soll und Heizintervalle stehen in einer Darstellung,
 * weil erst der Zusammenhang die Aussage ergibt: wann die Heizung lief und was sie bewirkt
 * hat. Drei Bilder nebeneinander beantworten die Frage nicht.
 *
 * Der Abrechnungsteil zeigt Fremdes neben Eigenem. Was die Abrechnung an
 * Verbrauchseinheiten ausweist, steht neben der eigenen Messung und wird nicht mit ihr
 * verrechnet — es gibt keinen belastbaren Faktor zwischen beidem.
 *
 * Der Vorjahresvergleich stellt neben den Raum auch das Wetter beider Zeiträume: Ohne es
 * bliebe offen, ob länger geheizt wurde oder nur der Winter kälter war.
 */
final class RoomDetailController extends AbstractController
{
    use ChecksProperty;

    #[Route('/raum/{id}', name: 'room_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(
        Room $room,
        RoomDetail $detail,
        RoomOverview $overview,
        HeatingProfileRepository $profiles,
        OverrideDeviceRepository $deviations,
        ScheduleForecast $forecast,
        ClockInterface $clock,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($room->getProperty(), $context);

        $property = $room->getProperty();
        // Welcher Plan hier gilt, gehört an den Raum: Wer sich über eine Temperatur
        // wundert, sucht die Erklärung dort und nicht in einer anderen Ansicht.
        $schedule = $forecast->forRoom($property, $room);

        return $this->render('room/detail.html.twig', [
            'room' => $room,
            'property' => $property,
            'tile' => $this->tileOf($overview->tilesFor($property), $room),
            'devices' => $detail->devicesOf($room),
            'now' => $clock->now(),
            // Eine laufende Abweichung erklärt einen Sollwert, der sonst niemandem
            // zuzuordnen wäre.
            'deviations' => $deviations->findDeviatingForRoom($room),
            'schedule' => $schedule,
            'heatingProfile' => null === $schedule ? null : $profiles->findForSchedule($schedule),
        ]);
    }

    #[Route('/raum/{id}/verlauf', name: 'room_history', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function history(
        Request $request,
        Room $room,
        AnalysisPeriods $periods,
        RoomSeries $series,
        RoomAnalysis $analysis,
        HeatingIntervalRepository $intervals,
        ClockInterface $clock,
        PropertyContext $context,
        WeatherService $weather,
    ): Response {
        $this->assertProperty($room->getProperty(), $context);

        $property = $room->getProperty();

        /** @var array<string, mixed> $query */
        $query = $request->query->all();
        // Ohne erfasste Abrechnungsperiode steht das Abrechnungsjahr nicht zur Wahl:
        // Eine Schaltfläche ohne Zeitraum dahinter verspräche etwas, was es nicht gibt.
        $hasBillingYear = $periods->hasBillingYear($property);
        $period = $periods->fromQuery($property, $query, $hasBillingYear);
        $before = $period->yearBefore();
        $metrics = $this->metricsOf($analysis->compare($property, $period), $room);

        return $this->render('room/history.html.twig', [
            'room' => $room,
            'period' => $period,
            'presets' => PeriodPreset::selectable($hasBillingYear),
            'chart' => $series->of($room, $period),
            'now' => $clock->now(),
            'metrics' => $metrics,
            'yearComparison' => null === $metrics ? null : new RoomComparison($metrics->current, $this->ownMetrics($analysis->of($property, $before), $room)),
            'before' => $before,
            'outside' => $weather->between($property, $period->from, $period->lastDay()),
            'outsideBefore' => $weather->between($property, $before->from, $before->lastDay()),
            'intervals' => $intervals->findForRoomBetween($room, $period->from, $period->until),
        ]);
    }

    #[Route('/raum/{id}/abrechnung', name: 'room_billing', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function billing(Room $room, RoomBilling $billing, PropertyContext $context): Response
    {
        $this->assertProperty($room->getProperty(), $context);

        return $this->render('room/billing.html.twig', [
            'room' => $room,
            'billing' => $billing->of($room),
        ]);
    }

    /**
     * @param list<RoomTile> $tiles
     */
    private function tileOf(array $tiles, Room $room): ?RoomTile
    {
        foreach ($tiles as $tile) {
            if ($tile->room->getId() === $room->getId()) {
                return $tile;
            }
        }

        return null;
    }

    /**
     * @param list<RoomMetrics> $metrics
     */
    private function ownMetrics(array $metrics, Room $room): ?RoomMetrics
    {
        foreach ($metrics as $entry) {
            if ($entry->room->getId() === $room->getId()) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param list<RoomComparison> $comparisons
     */
    private function metricsOf(array $comparisons, Room $room): ?RoomComparison
    {
        foreach ($comparisons as $comparison) {
            if ($comparison->room()->getId() === $room->getId()) {
                return $comparison;
            }
        }

        return null;
    }
}
