<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DeviceGroup;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Repository\DeviceGroupRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use Doctrine\Persistence\ObjectRepository;
use Symfony\Component\HttpFoundation\Request;

/**
 * Die Auswahl von Zimmern, Geräten und Gruppen — und die bestätigten Werte dazu.
 *
 * Jede Seite, die in die Wohnung greift, wählt gleich aus. Steuerung, Heizprofil und
 * Schnellaktionen brauchen dieselben drei Methoden; jede weitere Kopie wäre irgendwann die,
 * die eine abgeschaltete Auswahl anders behandelt.
 *
 * Was nicht zu lesen ist, fällt weg. Eine geratene Kennung in der Anfrage ergibt kein
 * Gerät und damit keinen Befehl, ohne dass eine Fehlerseite erscheint: Eine Auswahl aus
 * einem alten Formular ist kein Angriff, sondern ein veralteter Bildschirm.
 */
trait ChoosesDevices
{
    /**
     * @return array{rooms: list<Room>, devices: list<SmartHomeDevice>, groups: list<DeviceGroup>}
     */
    private function selectionOf(
        Request $request,
        Property $property,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
    ): array {
        // Eine Kennung aus einem anderen Objekt zählt nicht: Sonst stellte ein veränderter
        // Aufruf Geräte, die zur gezeigten Auswahl nicht gehören.
        $own = static fn (Room|SmartHomeDevice|DeviceGroup $entity): bool => $entity->getProperty()->getId() === $property->getId();

        return [
            'rooms' => array_values(array_filter($this->entitiesOf($request, 'zimmer', $rooms), $own)),
            'devices' => array_values(array_filter($this->entitiesOf($request, 'technik', $devices), $own)),
            'groups' => array_values(array_filter($this->entitiesOf($request, 'gruppen', $groups), $own)),
        ];
    }

    /**
     * Die bestätigten Zielwerte je Gerätekennung.
     *
     * Die Vorschau ist verbindlich: Gesendet wird, was dort stand — nicht, was eine zweite
     * Rechnung Sekunden später ergäbe.
     *
     * @return array<int, float>
     */
    private function confirmedOf(Request $request): array
    {
        /** @var array<int|string, mixed> $values */
        $values = $request->request->all('ziel');
        $confirmed = [];

        foreach ($values as $device => $celsius) {
            if (is_numeric($device) && is_numeric($celsius)) {
                $confirmed[(int) $device] = (float) $celsius;
            }
        }

        return $confirmed;
    }

    /**
     * @template T of object
     *
     * @param ObjectRepository<T> $repository
     *
     * @return list<T>
     */
    private function entitiesOf(Request $request, string $field, ObjectRepository $repository): array
    {
        /** @var array<int|string, mixed> $chosen */
        $chosen = $request->request->all($field);
        $found = [];

        foreach ($chosen as $id) {
            $entity = is_numeric($id) ? $repository->find((int) $id) : null;

            if (null !== $entity) {
                $found[] = $entity;
            }
        }

        return $found;
    }
}
