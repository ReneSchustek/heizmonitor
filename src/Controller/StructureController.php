<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Unit;
use App\Repository\BuildingRepository;
use App\Repository\RoomRepository;
use App\Repository\UnitRepository;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Struktur des gewählten Objekts: Gebäude, Einheiten, Räume.
 *
 * Die Zuordnung ist die eigentliche Auskunft — sie bleibt deshalb auf jeder Seite
 * erhalten: Die Übersicht sagt, welche Einheit in welchem Gebäude liegt, die Einheitsseite
 * zeigt die Einheit mit ihren Räumen. Getrennt werden nicht die Zusammenhänge, sondern die
 * Stapel: Drei Einheiten zu je acht Räumen wären über dreißig Zeilen mit je drei
 * Schaltflächen, und wer eine davon suchte, scrollte an allen anderen vorbei.
 */
#[Route('/struktur')]
#[IsGranted('ROLE_ADMIN')]
final class StructureController extends AbstractController
{
    use ChecksProperty;
    use ReportsStructureUse;

    #[Route('', name: 'structure', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, RoomRepository $rooms): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig');
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = [
                'unit' => $unit,
                // Nur die Zahl: Die Räume selbst stehen auf der Seite ihrer Einheit.
                'rooms' => \count($rooms->findForUnit($unit)),
            ];
        }

        return $this->render('structure/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/einheit/{id}', name: 'structure_unit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function unit(
        Unit $unit,
        PropertyContext $context,
        RoomRepository $rooms,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($unit->getProperty(), $context);

        return $this->render('structure/unit.html.twig', [
            'unit' => $unit,
            'rooms' => $rooms->findForUnit($unit),
            'inUse' => $this->describeDependencies($dependencies->of($unit), $translator),
        ]);
    }

    #[Route('/haus', name: 'structure_buildings', methods: ['GET'])]
    public function buildings(
        PropertyContext $context,
        BuildingRepository $buildings,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'building.section']);
        }

        $houses = [];

        foreach ($buildings->findFor($property) as $building) {
            $houses[] = [
                'building' => $building,
                'inUse' => $this->describeDependencies($dependencies->of($building), $translator),
            ];
        }

        return $this->render('structure/buildings.html.twig', [
            'property' => $property,
            'houses' => $houses,
        ]);
    }
}
