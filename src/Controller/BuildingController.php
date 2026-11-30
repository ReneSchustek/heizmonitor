<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Building;
use App\Form\BuildingType;
use App\Repository\BuildingRepository;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gebäude eines Objekts.
 *
 * Der Weg heißt `haus` und nicht `gebaeude`: Ein Umlaut gehört nicht in eine Adresse, und
 * seine Ersatzschreibung erst recht nicht. Was der Benutzer liest, steht im Katalog.
 */
#[Route('/struktur/haus')]
#[IsGranted('ROLE_ADMIN')]
final class BuildingController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;

    public function __construct(
        private readonly BuildingRepository $buildings,
    ) {
    }

    #[Route('/neu', name: 'building_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('properties');
        }

        return $this->edit($request, new Building($property, ''), 'building.created');
    }

    #[Route('/{id}/bearbeiten', name: 'building_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, Building $building, PropertyContext $context): Response
    {
        $this->assertProperty($building->getProperty(), $context);

        return $this->edit($request, $building, 'building.saved');
    }

    #[Route('/{id}/entfernen', name: 'building_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        Building $building,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($building->getProperty(), $context);

        $this->assertCsrfToken($request, 'building_remove');
        $hanging = $dependencies->of($building);

        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('structure_buildings');
        }

        $this->buildings->remove($building);
        $this->addFlash('success', 'building.removed');

        return $this->redirectToRoute('structure_buildings');
    }

    /**
     * Deaktivieren statt Löschen. Das ist der Weg für alles, woran Daten hängen — und für
     * alles, was einfach nicht mehr gebraucht wird, ohne dass die Geschichte dazu
     * verschwinden soll.
     */
    #[Route('/{id}/zustand', name: 'building_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Building $building, PropertyContext $context): Response
    {
        $this->assertProperty($building->getProperty(), $context);

        $this->assertCsrfToken($request, 'building_state');

        $building->setActive(!$building->isActive());
        $this->buildings->save($building);
        $this->addFlash('success', $building->isActive() ? 'structure.activated' : 'structure.deactivated');

        return $this->redirectToRoute('structure_buildings');
    }

    private function edit(Request $request, Building $building, string $message): Response
    {
        $form = $this->createForm(BuildingType::class, $building);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->buildings->save($building);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('structure_buildings');
        }

        return $this->render('structure/form.html.twig', [
            'form' => $form,
            'new_label' => 'building.new',
            'lead' => 'building.form_lead',
            'name' => null === $building->getId() ? null : $building->getName(),
            'back' => $this->generateUrl('structure_buildings'),
        ]);
    }
}
