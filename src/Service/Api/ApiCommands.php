<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Entity\ApiToken;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlOperation;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlPlanner;
use App\Service\HeatingControlService;
use App\ValueObject\ControlPlan;
use App\ValueObject\ExcludedDevice;
use App\ValueObject\PlannedChange;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Steuerbefehle über die Schnittstelle — in zwei Schritten.
 *
 * Ein Aufruf allein verstellt nichts: Der erste liefert die Vorschau, der zweite führt
 * aus. Eine Hausautomation, die sich vertut, soll nicht mit einer Zeile die ganze Wohnung
 * verstellen.
 *
 * Der zweite Aufruf legt vor, was er gesehen hat. Die Vorschau trägt einen Abdruck über
 * genau die Geräte und Werte, die darin standen; stimmt er beim Bestätigen nicht mehr, wird
 * abgewiesen. Damit bekommt der Aufrufer, was er bestätigt hat, und nicht das Ergebnis einer
 * zweiten Rechnung Sekunden später.
 *
 * Der Abdruck ist mit dem Anwendungsgeheimnis signiert. Ohne das wäre er eine Zahl, die
 * ein Aufrufer selbst ausrechnen könnte — und die Bestätigung damit wieder ein Aufruf.
 */
final readonly class ApiCommands
{
    public function __construct(
        private ControlPlanner $planner,
        private HeatingControlService $control,
        private SmartHomeDeviceRepository $devices,
        private RoomRepository $rooms,
        private ApiRepresentation $representation,
        private TranslatorInterface $translator,
        private Security $security,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    /**
     * Die Vorschau: was geschähe, wenn bestätigt wird.
     *
     * @param list<int> $roomIds
     * @param list<int> $deviceIds
     *
     * @return array<string, mixed>
     */
    public function preview(Property $property, array $roomIds, array $deviceIds, float $celsius): array
    {
        $plan = $this->planner->absolute($property, $this->devicesOf($property, $roomIds, $deviceIds), $celsius);

        return [
            'preview' => true,
            'changes' => array_map($this->change(...), $plan->changes),
            'excluded' => array_map($this->excluded(...), $plan->excluded),
            'confirmation' => $this->fingerprintOf($plan),
        ];
    }

    /**
     * Führt aus, was die Vorschau gezeigt hat — oder sagt, warum nicht.
     *
     * @param list<int> $roomIds
     * @param list<int> $deviceIds
     *
     * @return array{status: string, code?: string, group?: array<string, mixed>}
     */
    public function execute(Property $property, array $roomIds, array $deviceIds, float $celsius, string $confirmation): array
    {
        $devices = $this->devicesOf($property, $roomIds, $deviceIds);
        $plan = $this->planner->absolute($property, $devices, $celsius);

        if (!hash_equals($this->fingerprintOf($plan), $confirmation)) {
            return ['status' => 'refused', 'code' => 'preview_stale'];
        }

        if (!$plan->isExecutable()) {
            return ['status' => 'refused', 'code' => 'nothing_to_do'];
        }

        $confirmed = $this->planner->confirm($devices, $this->targetsOf($plan), ControlOperation::SetTarget);
        $result = $this->control->apply($confirmed, ControlOperation::SetTarget, $this->reason());
        $group = $result->group;

        if (null === $group) {
            return ['status' => 'refused', 'code' => 'nothing_to_do'];
        }

        return ['status' => 'accepted', 'group' => $this->representation->commandGroup($group)];
    }

    /**
     * Der Anlass, der in der Steuerungshistorie steht.
     *
     * Er nennt das Token und nicht die Person, die es ausgegeben hat. Wer später fragt,
     * warum das Bad um drei Uhr nachts auf 22 Grad ging, soll die Gegenstelle finden.
     */
    private function reason(): string
    {
        $token = $this->security->getUser();

        return $this->translator->trans('api.reason', [
            '%token%' => $token instanceof ApiToken ? $token->getName() : '',
        ]);
    }

    /**
     * Die Geräte, die gemeint sind — nur die dieses Objekts.
     *
     * @param list<int> $roomIds
     * @param list<int> $deviceIds
     *
     * @return list<SmartHomeDevice>
     */
    private function devicesOf(Property $property, array $roomIds, array $deviceIds): array
    {
        $rooms = [];
        $devices = [];

        foreach ($roomIds as $id) {
            $room = $this->rooms->find($id);

            if ($room instanceof Room) {
                $rooms[] = $room;
            }
        }

        foreach ($deviceIds as $id) {
            $device = $this->devices->find($id);

            if ($device instanceof SmartHomeDevice) {
                $devices[] = $device;
            }
        }

        $chosen = $this->planner->devicesOf($rooms, $devices, []);

        // Ein Token gehört zur Anwendung und nicht zu einem Objekt; die Grenze zieht deshalb
        // das Objekt aus der Anfrage. Ohne diese Prüfung stellte ein Aufruf Geräte eines
        // fremden Objekts.
        return array_values(array_filter(
            $chosen,
            static fn (SmartHomeDevice $device): bool => $device->getProperty()->getId() === $property->getId(),
        ));
    }

    /**
     * Der Abdruck über eine Vorschau: welches Gerät auf welchen Wert.
     *
     * Die ausgeschlossenen Geräte gehen nicht ein: Ob eines dazukommt oder wegfällt,
     * ändert nichts daran, was mit den übrigen geschieht.
     */
    private function fingerprintOf(ControlPlan $plan): string
    {
        $targets = $this->targetsOf($plan);
        ksort($targets);

        return hash_hmac('sha256', json_encode($targets, \JSON_THROW_ON_ERROR), $this->secret);
    }

    /**
     * Zielwert je Gerätekennung.
     *
     * @return array<int, float>
     */
    private function targetsOf(ControlPlan $plan): array
    {
        $targets = [];

        foreach ($plan->changes as $change) {
            $targets[(int) $change->device->getId()] = $change->target->value;
        }

        return $targets;
    }

    /**
     * @return array<string, mixed>
     */
    private function change(PlannedChange $change): array
    {
        return [
            'deviceId' => $change->device->getId(),
            'deviceName' => $change->device->getName(),
            'roomId' => $change->device->getRoom()?->getId(),
            'current' => $change->current,
            'target' => $change->target->value,
            'changes' => $change->changes(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function excluded(ExcludedDevice $excluded): array
    {
        return [
            'deviceId' => $excluded->device->getId(),
            'deviceName' => $excluded->device->getName(),
            'reason' => $excluded->reason,
        ];
    }
}
