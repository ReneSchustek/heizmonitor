<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Ob die Anlage das Gerät zuletzt noch gemeldet hat.
 *
 * `Missing` löscht nichts. Ein Gerät, das die Anlage nicht mehr nennt, kann getauscht,
 * abgemeldet oder nur batterieleer sein. In allen drei Fällen bleiben seine Messwerte
 * stehen — sie sind die Vergangenheit, und die ändert sich nicht dadurch, dass ein Gerät
 * heute fehlt.
 */
enum DeviceState: string
{
    /** Übernommen, seither ohne Rückmeldung. */
    case Unknown = 'unknown';

    /** Zuletzt von der Anlage gemeldet. */
    case Present = 'present';

    /** Zuletzt nicht mehr gemeldet — jemand sollte nachsehen. */
    case Missing = 'missing';

    public function label(): string
    {
        return 'device.state.'.$this->value;
    }
}
