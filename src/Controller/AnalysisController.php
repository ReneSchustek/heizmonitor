<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AnalysisColumn;
use App\Enum\PeriodPreset;
use App\Service\AnalysisPeriods;
use App\Service\PropertyContext;
use App\Service\RoomAnalysis;
use App\ValueObject\RoomComparison;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Die Temperaturanalyse: Kennzahlen je Raum über einen Zeitraum, verglichen mit dem
 * Vorzeitraum.
 *
 * Die Auswahl steht in der Adresszeile. Ein Ergebnis, das sich nicht weitergeben lässt,
 * ist die halbe Auswertung — wer etwas zeigen will, müsste sonst danebenstehen.
 */
final class AnalysisController extends AbstractController
{
    #[Route('/auswertung', name: 'analysis', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        AnalysisPeriods $periods,
        RoomAnalysis $analysis,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'analysis.title']);
        }

        /** @var array<string, mixed> $query */
        $query = $request->query->all();
        // Ohne erfasste Abrechnungsperiode steht das Abrechnungsjahr nicht zur Wahl:
        // Eine Schaltfläche ohne Zeitraum dahinter verspräche etwas, was es nicht gibt.
        $hasBillingYear = $periods->hasBillingYear($property);
        $period = $periods->fromQuery($property, $query, $hasBillingYear);
        // Was sich nicht lesen lässt, führt auf die Vorgabe: Eine Adresse aus einem alten
        // Lesezeichen soll etwas zeigen.
        $sort = AnalysisColumn::tryFrom(\is_string($query['sortierung'] ?? null) ? $query['sortierung'] : '') ?? AnalysisColumn::DEFAULT;

        return $this->render('analysis/index.html.twig', [
            'property' => $property,
            'period' => $period,
            'presets' => PeriodPreset::selectable($hasBillingYear),
            'comparisons' => $this->sorted($analysis->compare($property, $period), $sort),
            'sort' => $sort,
            'columns' => AnalysisColumn::cases(),
        ]);
    }

    /**
     * @param list<RoomComparison> $comparisons
     *
     * @return list<RoomComparison>
     */
    private function sorted(array $comparisons, AnalysisColumn $sort): array
    {
        usort($comparisons, $sort->compare(...));

        return $comparisons;
    }
}
