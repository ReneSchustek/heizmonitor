<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DeviceHistory;
use App\Entity\Unit;
use App\Form\DeviceHistoryType;
use App\Repository\DeviceHistoryRepository;
use App\Repository\UnitRepository;
use App\Service\MeterOverview;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die dokumentierten Gerätewechsel.
 *
 * Ein Wechsel ist eine Behauptung über eine Nachfolge, kein Eingriff in die Zeiträume.
 * Wer ihn einträgt, sagt, dass das eine Gerät das andere ersetzt hat. Ob Ausbau- und
 * Einbautag zusammenpassen, prüft die Anwendung und meldet den Widerspruch — sie richtet
 * ihn nicht.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/wechsel')]
final class DeviceHistoryController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly DeviceHistoryRepository $changes,
    ) {
    }

    #[Route('', name: 'meter_changes', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, MeterOverview $overview): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'meter.change.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = [
                'unit' => $unit,
                'changes' => $this->changes->findForUnit($unit),
                'defects' => $overview->defectsFor($unit),
            ];
        }

        return $this->render('meter/changes.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/neu/{unit}', name: 'meter_change_new', requirements: ['unit' => '\d+'], methods: ['GET', 'POST'])]
    public function create(Request $request, Unit $unit, PropertyContext $context): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        return $this->save($request, null, $unit, 'meter.change.created');
    }

    #[Route('/{id}/bearbeiten', name: 'meter_change_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, DeviceHistory $change, PropertyContext $context): Response
    {
        $this->assertProperty($change->getRemovedDevice()->getProperty(), $context);

        return $this->save($request, $change, $change->getRemovedDevice()->getUnit(), 'meter.change.saved');
    }

    #[Route('/{id}/entfernen', name: 'meter_change_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, DeviceHistory $change, PropertyContext $context): Response
    {
        $this->assertProperty($change->getRemovedDevice()->getProperty(), $context);
        $this->assertCsrfToken($request, 'meter_change_remove');

        // Der Wechsel geht, die Geräte bleiben. Aus der dokumentierten Nachfolge wird damit
        // wieder eine vermutete — und die Zeiträume, die jemand eingetragen hat, rührt das
        // Löschen nicht an.
        $this->changes->remove($change);
        $this->addFlash('success', 'meter.change.removed');

        return $this->redirectToRoute('meter_changes');
    }

    private function save(Request $request, ?DeviceHistory $change, Unit $unit, string $message): Response
    {
        $form = $this->createForm(DeviceHistoryType::class, $change, ['unit' => $unit]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof DeviceHistory);

            if ($saved->getRemovedDevice()->getId() === $saved->getInstalledDevice()->getId()) {
                // Ein Gerät, das sich selbst ersetzt, ist kein Wechsel. Gespeichert ergäbe
                // es eine Kette mit einem Glied, die jede Prüfung durcheinanderbrächte.
                $this->addFlash('error', 'meter.change.same_device');
            } else {
                $this->changes->save($saved);
                $this->addFlash('success', $message);

                return $this->redirectToRoute('meter_changes');
            }
        }

        return $this->render('meter/change-form.html.twig', [
            'form' => $form,
            'change' => $change,
            'unit' => $unit,
        ]);
    }
}
