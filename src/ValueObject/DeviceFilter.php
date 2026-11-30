<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Entity\SmartHomeDevice;
use App\Enum\DeviceState;
use App\Enum\DeviceType;

/**
 * Was von der Geräteliste gerade zu sehen ist.
 *
 * Die Auswahl steht in der Adresse und nicht in der Sitzung: So übersteht sie den Weg in
 * eine Detailansicht und zurück, und ein Verweis auf „alle gestörten Geräte" lässt sich
 * weitergeben.
 *
 * Ohne Raum ist eine eigene Auswahl. Ein Gerät ohne Zuordnung ist der Fall, den man
 * sucht, wenn man aufräumen will — er darf nicht zwischen den zugeordneten verschwinden.
 */
final readonly class DeviceFilter
{
    /** Der Wert der Raumauswahl, der für „noch keinem Raum zugeordnet" steht. */
    public const string WITHOUT_ROOM = 'ohne';

    public function __construct(
        public string $search = '',
        public ?DeviceType $type = null,
        public ?DeviceState $state = null,
        public ?int $connection = null,
        public ?int $room = null,
        public bool $withoutRoom = false,
    ) {
    }

    /**
     * @param array<string, string> $query die Werte aus der Adresse
     */
    public static function fromQuery(array $query): self
    {
        $room = trim($query['raum'] ?? '');

        return new self(
            trim($query['search'] ?? ''),
            DeviceType::tryFrom($query['typ'] ?? ''),
            DeviceState::tryFrom($query['zustand'] ?? ''),
            self::number($query['verbindung'] ?? ''),
            self::WITHOUT_ROOM === $room ? null : self::number($room),
            self::WITHOUT_ROOM === $room,
        );
    }

    public function isActive(): bool
    {
        return '' !== $this->search
            || null !== $this->type
            || null !== $this->state
            || null !== $this->connection
            || null !== $this->room
            || $this->withoutRoom;
    }

    /**
     * @param list<SmartHomeDevice> $devices
     *
     * @return list<SmartHomeDevice>
     */
    public function apply(array $devices): array
    {
        return array_values(array_filter($devices, fn (SmartHomeDevice $device): bool => $this->matches($device)));
    }

    public function matches(SmartHomeDevice $device): bool
    {
        return $this->matchesSearch($device)
            && (null === $this->type || $device->getType() === $this->type)
            && (null === $this->state || $device->getState() === $this->state)
            && (null === $this->connection || $device->getConnection()->getId() === $this->connection)
            && $this->matchesRoom($device);
    }

    private function matchesSearch(SmartHomeDevice $device): bool
    {
        return '' === $this->search
            || false !== mb_stripos($device->getName(), $this->search)
            || false !== mb_stripos($device->getModel(), $this->search);
    }

    private function matchesRoom(SmartHomeDevice $device): bool
    {
        if ($this->withoutRoom) {
            return null === $device->getRoom();
        }

        return null === $this->room || $device->getRoom()?->getId() === $this->room;
    }

    private static function number(string $value): ?int
    {
        return ctype_digit($value) ? (int) $value : null;
    }
}
