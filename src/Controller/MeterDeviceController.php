<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Entity\Unit;
use App\Form\MeterDeviceType;
use App\Repository\DeviceHistoryRepository;
use App\Repository\MeterDeviceRepository;
use App\Repository\MeterReadingRepository;
use App\Repository\RoomRepository;
use App\Repository\UnitRepository;
use App\Service\MeterOverview;
use App\Service\PropertyContext;
use App\Service\RoomSuggestions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Erfassungsgeräte eines Objekts — Übersicht, Stammdaten und Raumzuordnung.
 *
 * Zugeordnet wird nie automatisch. Die Maske schlägt Räume nach Namensähnlichkeit vor
 * und setzt keinen davon. „Bad" und „Badezimmer" sind wahrscheinlich dasselbe, und
 * wahrscheinlich ist keine Grundlage für eine Zahl, die später eine Abrechnung stützt.
 *
 * Ein Gerät mit Ablesungen wird nicht gelöscht. Sonst verschwände der Verbrauch, den
 * eine Abrechnung ausweist, und mit ihm die Hälfte eines Gerätewechsels.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/erfassung')]
final class MeterDeviceController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly MeterDeviceRepository $devices,
        private readonly MeterOverview $overview,
    ) {
    }

    #[Route('', name: 'meter_devices', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'meter.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = ['unit' => $unit, 'rooms' => $this->overview->forUnit($unit)];
        }

        return $this->render('meter/devices.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/neu/{unit}', name: 'meter_device_new', requirements: ['unit' => '\d+'], methods: ['GET', 'POST'])]
    public function create(Request $request, Unit $unit, PropertyContext $context, RoomRepository $rooms, RoomSuggestions $suggestions): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        return $this->save($request, null, $unit, $rooms, $suggestions, 'meter.device.created');
    }

    #[Route('/{id}/bearbeiten', name: 'meter_device_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, MeterDevice $device, PropertyContext $context, RoomRepository $rooms, RoomSuggestions $suggestions): Response
    {
        $this->assertProperty($device->getProperty(), $context);

        return $this->save($request, $device, $device->getUnit(), $rooms, $suggestions, 'meter.device.saved');
    }

    /**
     * Übernimmt einen vorgeschlagenen Raum — auf ausdrücklichen Klick.
     */
    #[Route('/{id}/raum/{room}', name: 'meter_device_assign', requirements: ['id' => '\d+', 'room' => '\d+'], methods: ['POST'])]
    public function assign(Request $request, MeterDevice $device, Room $room, PropertyContext $context): Response
    {
        $this->assertProperty($device->getProperty(), $context);
        $this->assertProperty($room->getProperty(), $context);
        $this->assertCsrfToken($request, 'meter_device_assign');

        if ($room->getUnit()->getId() !== $device->getUnit()->getId()) {
            // Ein Raum einer anderen Wohnung wäre eine Zuordnung über die Einheit hinweg —
            // und damit ein Verbrauch, der in der falschen Abrechnung landet.
            $this->addFlash('error', 'meter.device.room_other_unit');

            return $this->redirectToRoute('meter_devices');
        }

        $device->setRoom($room);
        $this->devices->save($device);
        $this->addFlash('success', 'meter.device.assigned');

        return $this->redirectToRoute('meter_devices');
    }

    /**
     * Hebt die Raumzuordnung auf. Das Gerät bleibt und zählt weiter.
     */
    #[Route('/{id}/raum-aufheben', name: 'meter_device_unassign', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function unassign(Request $request, MeterDevice $device, PropertyContext $context): Response
    {
        $this->assertProperty($device->getProperty(), $context);
        $this->assertCsrfToken($request, 'meter_device_unassign');

        $device->setRoom(null);
        $this->devices->save($device);
        $this->addFlash('success', 'meter.device.unassigned');

        return $this->redirectToRoute('meter_devices');
    }

    #[Route('/{id}/entfernen', name: 'meter_device_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        MeterDevice $device,
        PropertyContext $context,
        MeterReadingRepository $readings,
        DeviceHistoryRepository $changes,
    ): Response {
        $this->assertProperty($device->getProperty(), $context);
        $this->assertCsrfToken($request, 'meter_device_remove');

        if ($readings->countForDevice($device) > 0 || $changes->countForDevice($device) > 0) {
            // An dem Gerät hängt ein abgerechneter Verbrauch oder ein Tauschprotokoll. Es zu
            // löschen nähme beides mit — und die Summe des Raums wäre danach eine andere,
            // ohne dass sich an der Abrechnung etwas geändert hätte.
            $this->addFlash('error', 'meter.device.in_use');

            return $this->redirectToRoute('meter_devices');
        }

        $this->devices->remove($device);
        $this->addFlash('success', 'meter.device.removed');

        return $this->redirectToRoute('meter_devices');
    }

    /**
     * Die Maske für ein neues oder ein bestehendes Gerät.
     *
     * Ein neues Gerät entsteht erst aus dem Formular. Ein vorab angelegtes bekäme beim
     * Absenden die leere Pflichtangabe direkt eingetragen — und `setNumber()` nimmt kein
     * `null`. Statt der Meldung am Feld stünde dann eine Fehlerseite.
     */
    private function save(
        Request $request,
        ?MeterDevice $device,
        Unit $unit,
        RoomRepository $rooms,
        RoomSuggestions $suggestions,
        string $message,
    ): Response {
        $form = $this->createForm(MeterDeviceType::class, $device, ['unit' => $unit]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof MeterDevice);
            $this->devices->save($saved);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('meter_devices');
        }

        return $this->render('meter/device-form.html.twig', [
            'form' => $form,
            'device' => $device,
            'unit' => $unit,
            // Vorschläge gibt es erst zu einem Gerät, das eine Bezeichnung trägt.
            'suggestions' => null === $device ? [] : $suggestions->forDevice($device, $rooms->findForUnit($unit)),
        ]);
    }
}
