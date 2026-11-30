<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\MeterDevice;
use App\Entity\Room;
use App\Enum\BillingField;
use App\Enum\FindingSeverity;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Ob jeder Raum eine Ablesung hat und jedes Gerät der Abrechnung bekannt ist.
 *
 * Ein Raum ohne Ablesung ist keine Null. Er ist eine Lücke: Entweder hat der Abrechner
 * ihn übersehen, oder dort hängt kein Gerät. Beides gehört in den Bericht, und die
 * Unterscheidung trifft der Mensch mit der Abrechnung vor sich.
 *
 * Eine unbekannte Gerätenummer wiegt schwerer. Sie steht auf der Abrechnung, gehört aber
 * zu keinem erfassten Gerät — entweder fehlt der Anwendung ein Gerätewechsel, oder die
 * Abrechnung rechnet ein fremdes Gerät mit.
 */
final readonly class DeviceCoverageCheck implements BillingCheck
{
    public function key(): string
    {
        return 'device_coverage';
    }

    public function check(ReviewInput $input): array
    {
        return [$this->roomsWithoutReading($input), $this->unknownDevices($input)];
    }

    private function roomsWithoutReading(ReviewInput $input): ReviewFinding
    {
        $covered = [];

        foreach ($input->readings as $reading) {
            $room = $reading->getRoom();

            if ($room instanceof Room) {
                $covered[(int) $room->getId()] = true;
            }
        }

        $missing = array_values(array_filter(
            $input->rooms,
            static fn (Room $room): bool => !isset($covered[(int) $room->getId()]),
        ));

        if ([] === $missing) {
            return new ReviewFinding($this->key(), FindingSeverity::Normal);
        }

        return new ReviewFinding(
            $this->key(),
            FindingSeverity::Notice,
            params: [
                '%count%' => (string) \count($missing),
                '%rooms%' => implode(', ', array_map(static fn (Room $room): string => $room->getName(), $missing)),
            ],
        );
    }

    private function unknownDevices(ReviewInput $input): ReviewFinding
    {
        $known = array_map(static fn (MeterDevice $device): string => $device->getNumber(), $input->devices);
        $unknown = [];
        $source = null;

        foreach ($input->valuesOf(BillingField::DeviceNumber) as $value) {
            $number = trim((string) $value->effectiveValue());

            if ('' !== $number && !\in_array($number, $known, true)) {
                $unknown[] = $number;
                $source ??= $value;
            }
        }

        if ([] === $unknown) {
            return new ReviewFinding('device_unknown', FindingSeverity::Normal);
        }

        return new ReviewFinding(
            'device_unknown',
            FindingSeverity::Remarkable,
            params: ['%count%' => (string) \count($unknown), '%devices%' => implode(', ', $unknown)],
            source: $source,
        );
    }
}
