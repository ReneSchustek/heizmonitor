<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Enum\ChainDefectKind;
use App\Enum\FindingSeverity;
use App\ValueObject\ChainDefect;
use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;

/**
 * Ob die Zeiträume der Erfassungsgeräte lückenlos aneinanderpassen.
 *
 * Eine Lücke zwischen zwei Geräten ist ein nicht gezählter Zeitraum. Der Verbrauch
 * dieser Tage steht auf keiner Zeile — und die Jahressumme sieht trotzdem vollständig aus.
 *
 * Ein dokumentierter Wechsel wiegt schwerer als eine vermutete Nachfolge. Wo ein
 * Tauschprotokoll die Geräte verbindet, ist die Lücke ein Widerspruch zu einer Eintragung;
 * wo keines ist, kann es auch ein zweiter Heizkörper sein.
 */
final readonly class DeviceChainCheck implements BillingCheck
{
    public function key(): string
    {
        return 'device_chain';
    }

    public function check(ReviewInput $input): array
    {
        if ([] === $input->chainDefects) {
            return [new ReviewFinding($this->key(), FindingSeverity::Normal)];
        }

        $documented = array_values(array_filter(
            $input->chainDefects,
            static fn (ChainDefect $defect): bool => $defect->documented,
        ));

        return [new ReviewFinding(
            $this->key(),
            [] === $documented ? FindingSeverity::Notice : FindingSeverity::Remarkable,
            params: [
                '%count%' => (string) \count($input->chainDefects),
                '%gaps%' => (string) \count(array_filter(
                    $input->chainDefects,
                    static fn (ChainDefect $defect): bool => ChainDefectKind::Gap === $defect->kind,
                )),
                '%rooms%' => implode(', ', $this->roomsOf($input->chainDefects)),
            ],
        )];
    }

    /**
     * @param list<ChainDefect> $defects
     *
     * @return list<string>
     */
    private function roomsOf(array $defects): array
    {
        $names = [];

        foreach ($defects as $defect) {
            $names[$defect->room?->getName() ?? ''] = true;
        }

        unset($names['']);

        return array_keys($names);
    }
}
