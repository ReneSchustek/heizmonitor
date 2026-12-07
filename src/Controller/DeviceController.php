<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Room;
use App\Entity\SmartHomeConnection;
use App\Entity\SmartHomeDevice;
use App\Enum\DeviceState;
use App\Enum\DeviceType;
use App\Form\SmartHomeDeviceType;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\DeviceDiscovery;
use App\Service\DeviceRooms;
use App\Service\DeviceSynchronisation;
use App\Service\LiveReadings;
use App\Service\PropertyContext;
use App\ValueObject\DeviceFilter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Geräte hinter den Verbindungen eines Objekts.
 *
 * Der Weg heißt `technik` und nicht `geraete`: Ein Umlaut gehört nicht in eine Adresse, und
 * seine Ersatzschreibung erst recht nicht. Was der Benutzer liest, steht im Katalog.
 *
 * Gefunden ist nicht übernommen. Die Suche zeigt, was da ist; angelegt wird, was
 * jemand ankreuzt — mit dem Raum in derselben Maske. Auf jede Übernahme eine zweite Runde
 * Zuordnung folgen zu lassen, wäre doppelte Arbeit für dieselbe Entscheidung.
 */
#[IsGranted('ROLE_ADMIN')]
final class DeviceController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    #[Route('/technik', name: 'devices', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        SmartHomeDeviceRepository $devices,
        SmartHomeConnectionRepository $links,
        RoomRepository $rooms,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'device.title']);
        }

        // Eine veränderte Adresse kann Felder liefern; der Filter kennt nur Text.
        $query = array_filter($request->query->all(), \is_string(...));
        $filter = DeviceFilter::fromQuery($query);

        return $this->render('device/index.html.twig', [
            'property' => $property,
            'devices' => $filter->apply($devices->findForProperty($property)),
            'filter' => $filter,
            'types' => DeviceType::cases(),
            'states' => DeviceState::cases(),
            'connections' => $links->findFor($property),
            'rooms' => $rooms->findFor($property),
        ]);
    }

    /**
     * Das Gerätedetail. Die Momentaufnahme steht nicht darin — sie wird nachgeladen, wenn
     * jemand sie sehen will.
     */
    #[Route('/technik/{id}', name: 'device_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(SmartHomeDevice $device, PropertyContext $context): Response
    {
        $this->assertProperty($device->getProperty(), $context);

        return $this->render('device/detail.html.twig', ['device' => $device]);
    }

    /**
     * Die Momentaufnahme eines Geräts, als Ausschnitt für die Seite.
     */
    #[Route('/technik/{id}/werte', name: 'device_live', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function live(SmartHomeDevice $device, LiveReadings $live, PropertyContext $context): Response
    {
        $this->assertProperty($device->getProperty(), $context);

        return $this->render('device/_live.html.twig', ['reading' => $live->forDevice($device)]);
    }

    /**
     * Die Momentaufnahme eines Raums mit allen seinen Geräten.
     */
    #[Route('/technik/raum/{id}', name: 'room_live', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function room(Room $room, PropertyContext $context): Response
    {
        $this->assertProperty($room->getProperty(), $context);

        return $this->render('device/room.html.twig', ['room' => $room]);
    }

    #[Route('/technik/raum/{id}/werte', name: 'room_live_values', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function roomValues(Room $room, LiveReadings $live, PropertyContext $context): Response
    {
        $this->assertProperty($room->getProperty(), $context);

        return $this->render('device/_room-live.html.twig', ['live' => $live->forRoom($room)]);
    }

    /**
     * Die Suche an einer Verbindung. Sie fragt die Anlage und legt nichts an.
     */
    #[Route('/verbindungen/{id}/technik', name: 'devices_discover', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function discover(
        SmartHomeConnection $connection,
        DeviceDiscovery $discovery,
        RoomRepository $rooms,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($connection->getProperty(), $context);

        return $this->render('device/discover.html.twig', [
            'connection' => $connection,
            'offers' => $discovery->offers($connection),
            'rooms' => $rooms->findFor($connection->getProperty()),
        ]);
    }

    #[Route('/verbindungen/{id}/technik', name: 'devices_adopt', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function adopt(
        Request $request,
        SmartHomeConnection $connection,
        DeviceDiscovery $discovery,
        RoomRepository $rooms,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'devices_adopt');

        $adopted = $discovery->adopt($connection, $this->selection($request, $connection, $rooms));

        $this->addFlash('success', [] === $adopted ? 'device.none_selected' : 'device.adopted');

        return $this->redirectToRoute('devices');
    }

    /**
     * Der Abgleich. Er meldet vier Fälle und entscheidet keinen davon selbst — außer den
     * Fähigkeiten: Was ein Gerät kann, bestimmt das Gerät.
     */
    #[Route('/verbindungen/{id}/abgleich', name: 'devices_sync', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function synchronise(
        Request $request,
        SmartHomeConnection $connection,
        DeviceSynchronisation $synchronisation,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'devices_sync');

        return $this->render('device/sync.html.twig', [
            'connection' => $connection,
            'report' => $synchronisation->synchronise($connection),
        ]);
    }

    #[Route('/technik/{id}/bearbeiten', name: 'device_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SmartHomeDevice $device,
        SmartHomeDeviceRepository $devices,
        DeviceRooms $rooms,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($device->getProperty(), $context);

        $before = $device->getName();
        $form = $this->createForm(SmartHomeDeviceType::class, $device, [
            'property' => $device->getConnection()->getProperty(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $name = $form->get('name')->getData();

            if (\is_string($name) && $name !== $before) {
                $device->rename($name);
            }

            $devices->save($device);

            // Der Raum zuletzt und über den Dienst: Er schließt den bisherigen Zeitraum ab
            // und öffnet einen neuen, statt die Vergangenheit umzuschreiben.
            $chosen = $form->get('room')->getData();
            $rooms->place($device, $chosen instanceof Room ? $chosen : null);

            $this->addFlash('success', 'device.saved');

            return $this->redirectToRoute('devices');
        }

        return $this->render('device/form.html.twig', ['form' => $form, 'device' => $device]);
    }

    /**
     * Übernimmt den Namen der Anlage — auf Wunsch und nicht von selbst.
     */
    #[Route('/technik/{id}/name', name: 'device_accept_name', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acceptName(
        Request $request,
        SmartHomeDevice $device,
        SmartHomeDeviceRepository $devices,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($device->getProperty(), $context);

        $this->assertCsrfToken($request, 'device_accept_name');

        $device->acceptProviderName();
        $devices->save($device);
        $this->addFlash('success', 'device.name_accepted');

        return $this->redirectToRoute('devices');
    }

    #[Route('/technik/{id}/zustand', name: 'device_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(
        Request $request,
        SmartHomeDevice $device,
        SmartHomeDeviceRepository $devices,
        PropertyContext $context,
    ): Response {
        $this->assertProperty($device->getProperty(), $context);

        $this->assertCsrfToken($request, 'device_state');

        $device->setActive(!$device->isActive());
        $devices->save($device);
        $this->addFlash('success', $device->isActive() ? 'device.activated' : 'device.deactivated');

        return $this->redirectToRoute('devices');
    }

    /**
     * Was angekreuzt wurde, mit dem Raum daneben.
     *
     * Der Raum wird gegen das Objekt der Verbindung geprüft: Eine Kennung aus dem
     * Anfragekörper ist erst dann ein Raum, wenn sie auch zu diesem Objekt gehört.
     *
     * @return array<string, Room|null>
     */
    private function selection(Request $request, SmartHomeConnection $connection, RoomRepository $rooms): array
    {
        $chosen = $request->request->all('device');
        $available = [];

        foreach ($rooms->findFor($connection->getProperty()) as $room) {
            $available[(string) $room->getId()] = $room;
        }

        $selection = [];

        foreach ($chosen as $externalId => $entry) {
            if (!\is_array($entry) || !isset($entry['adopt'])) {
                continue;
            }

            $selection[(string) $externalId] = $available[(string) ($entry['room'] ?? '')] ?? null;
        }

        return $selection;
    }
}
