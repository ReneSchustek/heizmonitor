<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Room;
use App\Entity\Unit;
use App\Form\RoomType;
use App\Repository\RoomRepository;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Räume einer Einheit.
 */
#[Route('/struktur/raum')]
#[IsGranted('ROLE_ADMIN')]
final class RoomController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;

    public function __construct(
        private readonly RoomRepository $rooms,
    ) {
    }

    #[Route('/neu/{unit}', name: 'room_new', requirements: ['unit' => '\d+'], methods: ['GET', 'POST'])]
    public function create(Request $request, Unit $unit, PropertyContext $context): Response
    {
        // Die Einheit kommt aus der Adresse. Geprüft wird trotzdem, ob sie zum gewählten
        // Objekt gehört — sonst legte eine erratene Kennung einen Raum in fremder Wohnung an.
        $this->assertProperty($unit->getProperty(), $context);

        return $this->edit($request, new Room($unit, '', $this->rooms->nextPosition($unit)), 'room.created');
    }

    #[Route('/{id}/bearbeiten', name: 'room_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, Room $room, PropertyContext $context): Response
    {
        $this->assertProperty($room->getProperty(), $context);

        return $this->edit($request, $room, 'room.saved');
    }

    #[Route('/{id}/entfernen', name: 'room_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        Room $room,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($room->getProperty(), $context);

        $this->assertCsrfToken($request, 'room_remove');
        $hanging = $dependencies->of($room);

        // Sobald Messwerte an einem Raum hängen, ist Löschen ausgeschlossen. Der Raum wird
        // dann deaktiviert: unsichtbar in der Gegenwart, vollständig da in jeder Auswertung
        // der Vergangenheit.
        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('structure_unit', ['id' => $room->getUnit()->getId()]);
        }

        $this->rooms->remove($room);
        $this->addFlash('success', 'room.removed');

        return $this->redirectToRoute('structure_unit', ['id' => $room->getUnit()->getId()]);
    }

    /**
     * Die neue Reihenfolge einer Einheit, wie sie das Ziehen im Browser ergeben hat.
     *
     * Gespeichert wird sofort und ohne Nachfrage: Wer sortiert, hat entschieden. Eine
     * Schaltfläche „Reihenfolge speichern" wäre ein zweiter Schritt für eine Handlung, die
     * bereits abgeschlossen aussieht.
     */
    #[Route('/reihenfolge', name: 'room_order', methods: ['POST'])]
    public function reorder(Request $request, PropertyContext $context): JsonResponse
    {
        $this->assertCsrfToken($request, 'room_order');

        $property = $context->current();
        $sorted = [];

        foreach ($request->request->all('room') as $id) {
            $room = \is_numeric($id) ? $this->rooms->find((int) $id) : null;

            // Ein Raum eines anderen Objekts wird übergangen, nicht abgewiesen: Die
            // übrigen sollen trotzdem in die gewünschte Reihenfolge kommen.
            if (null === $room || $room->getProperty() !== $property) {
                continue;
            }

            $room->setPosition(\count($sorted));
            $sorted[] = $room;
        }

        $this->rooms->saveOrder($sorted);

        return new JsonResponse(['sorted' => \count($sorted)]);
    }

    /**
     * Deaktivieren statt Löschen: Der Raum verschwindet aus der Gegenwart und bleibt in
     * jeder Auswertung der Vergangenheit vollständig sichtbar.
     */
    #[Route('/{id}/zustand', name: 'room_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Room $room, PropertyContext $context): Response
    {
        $this->assertProperty($room->getProperty(), $context);

        $this->assertCsrfToken($request, 'room_state');

        $room->setActive(!$room->isActive());
        $this->rooms->save($room);
        $this->addFlash('success', $room->isActive() ? 'structure.activated' : 'structure.deactivated');

        return $this->redirectToRoute('structure_unit', ['id' => $room->getUnit()->getId()]);
    }

    private function edit(Request $request, Room $room, string $message): Response
    {
        $form = $this->createForm(RoomType::class, $room);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->rooms->save($room);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('structure_unit', ['id' => $room->getUnit()->getId()]);
        }

        return $this->render('structure/form.html.twig', [
            'form' => $form,
            'new_label' => 'room.new',
            'lead' => 'room.form_lead',
            'name' => null === $room->getId() ? null : $room->getName(),
            'back' => $this->generateUrl('structure_unit', ['id' => $room->getUnit()->getId()]),
        ]);
    }
}
