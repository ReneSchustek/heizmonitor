<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\ConsumptionColumn;
use App\Repository\UnitRepository;
use App\Service\ConsumptionComparison;
use App\Service\PropertyContext;
use App\ValueObject\ConsumptionRow;
use App\ValueObject\ConsumptionSort;
use App\ValueObject\ConsumptionTable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Der Verbrauchsvergleich über die Abrechnungsjahre.
 *
 * Die Frage dahinter: Warum verdoppeln sich die abgerechneten Einheiten eines Raums von
 * einem Jahr aufs nächste, ohne dass sich am Heizen etwas geändert hätte? Die Tabelle ist
 * einfach; die Sorgfalt steckt in dem, was neben den Zahlen steht.
 *
 * Die Ordnung steht in der Adresszeile. Ein Ergebnis soll sich weitergeben lassen —
 * „sieh dir das Wohnzimmer an" ist mit einem Verweis eine Auskunft und ohne ihn eine
 * Suchaufgabe.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/vergleich')]
final class ConsumptionController extends AbstractController
{
    #[Route('', name: 'consumption_comparison', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        UnitRepository $units,
        ConsumptionComparison $comparison,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'consumption.title']);
        }

        $sort = ConsumptionSort::fromQuery($request->query->getString('sortierung'));
        // Die Zeichnung zeigt entweder alle Räume als Balkengruppen oder einen einzelnen
        // als Linie. Welchen, steht in der Adresszeile — damit sich auch diese Ansicht
        // weitergeben lässt.
        $selected = $request->query->getInt('raum');
        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $table = $comparison->forUnit($unit, $sort);
            $entries[] = ['unit' => $unit, 'table' => $table, 'single' => $this->rowOf($table, $selected)];
        }

        return $this->render('meter/comparison.html.twig', [
            'property' => $property,
            'entries' => $entries,
            'sort' => $sort,
            'selected' => $selected,
            'columns' => ConsumptionColumn::cases(),
        ]);
    }

    /**
     * Die Zeile des gewählten Raums — oder nichts, wenn keiner gewählt ist oder der
     * gewählte zu einer anderen Einheit gehört.
     *
     * Eine geratene Kennung in der Adresszeile führt damit auf die Balken und nicht auf
     * eine Fehlerseite.
     */
    private function rowOf(ConsumptionTable $table, int $roomId): ?ConsumptionRow
    {
        if (0 === $roomId) {
            return null;
        }

        foreach ($table->rows as $row) {
            if ($row->room?->getId() === $roomId) {
                return $row;
            }
        }

        return null;
    }
}
