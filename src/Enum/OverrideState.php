<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Wo eine Auszeit gerade steht.
 *
 * `Failed` ist der ernste Fall. Eine Absenkung, die nicht beendet wurde, heizt die
 * Wohnung wochenlang nicht. Der Zustand bleibt deshalb stehen und verschwindet nicht von
 * selbst — er wird erst still, wenn jemand ihn zur Kenntnis nimmt.
 */
enum OverrideState: string
{
    /** Angelegt, der Beginn liegt noch vor uns. */
    case Planned = 'planned';

    /** Läuft: Die Sollwerte sind gesetzt. */
    case Active = 'active';

    /** Die Wiederherstellung läuft oder wird wiederholt. */
    case Restoring = 'restoring';

    /** Beendet, der Vorzustand steht wieder. */
    case Completed = 'completed';

    /** Die Wiederherstellung ist endgültig gescheitert. */
    case Failed = 'failed';

    /** Vorzeitig beendet, bevor sie begonnen hatte. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return 'override.state.'.$this->value;
    }

    /**
     * Ob an den Geräten gerade ein abweichender Wert steht.
     */
    public function isDeviating(): bool
    {
        return self::Active === $this || self::Restoring === $this || self::Failed === $this;
    }

    /**
     * Ob hier noch etwas zu tun ist.
     */
    public function isOpen(): bool
    {
        return self::Completed !== $this && self::Cancelled !== $this;
    }
}
