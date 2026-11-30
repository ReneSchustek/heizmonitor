<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Unit;
use App\Form\UnitType;
use App\Repository\BuildingRepository;
use App\Repository\UnitRepository;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Einheiten eines Objekts — die Wohnungen, auf die sich Abrechnungen beziehen.
 */
#[Route('/struktur/einheit')]
#[IsGranted('ROLE_ADMIN')]
final class UnitController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;

    public function __construct(
        private readonly UnitRepository $units,
        private readonly BuildingRepository $buildings,
    ) {
    }

    #[Route('/neu', name: 'unit_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('properties');
        }

        return $this->edit($request, new Unit($property, ''), 'unit.created');
    }

    #[Route('/{id}/bearbeiten', name: 'unit_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, Unit $unit, PropertyContext $context): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        return $this->edit($request, $unit, 'unit.saved');
    }

    #[Route('/{id}/entfernen', name: 'unit_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        Unit $unit,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($unit->getProperty(), $context);

        $this->assertCsrfToken($request, 'unit_remove');
        $hanging = $dependencies->of($unit);

        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('structure_unit', ['id' => $unit->getId()]);
        }

        $this->units->remove($unit);
        $this->addFlash('success', 'unit.removed');

        // Die Einheit ist fort; ihre Seite gibt es nicht mehr.
        return $this->redirectToRoute('structure');
    }

    #[Route('/{id}/zustand', name: 'unit_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Unit $unit, PropertyContext $context): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        $this->assertCsrfToken($request, 'unit_state');

        $unit->setActive(!$unit->isActive());
        $this->units->save($unit);
        $this->addFlash('success', $unit->isActive() ? 'structure.activated' : 'structure.deactivated');

        return $this->redirectToRoute('structure_unit', ['id' => $unit->getId()]);
    }

    private function edit(Request $request, Unit $unit, string $message): Response
    {
        // Zur Wahl stehen ausschließlich Gebäude des eigenen Objekts. Eine freie Abfrage
        // böte die Gebäude aller Objekte an — und eine Einheit landete im falschen Haus.
        $form = $this->createForm(UnitType::class, $unit, [
            'buildings' => $this->buildings->findActiveFor($unit->getProperty()),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->units->save($unit);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('structure_unit', ['id' => $unit->getId()]);
        }

        return $this->render('structure/form.html.twig', [
            'form' => $form,
            'new_label' => 'unit.new',
            'lead' => 'unit.form_lead',
            'name' => null === $unit->getId() ? null : $unit->getName(),
            // Eine Einheit, die es noch nicht gibt, hat keine Seite: Dort führt der
            // Rückweg auf die Übersicht.
            'back' => null === $unit->getId()
                ? $this->generateUrl('structure')
                : $this->generateUrl('structure_unit', ['id' => $unit->getId()]),
        ]);
    }
}
