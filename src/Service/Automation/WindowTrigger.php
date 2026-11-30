<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Enum\Capability;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;

/**
 * Ein Fensterkontakt meldet offen oder geschlossen.
 *
 * Ohne Kontakt keine Aussage über ein Fenster. Ein Gerät ohne `window.read` löst hier
 * nie aus — und weil das eine Automation ergäbe, die nie schaltet, lässt sie sich damit auch
 * gar nicht erst anlegen.
 *
 * „Nicht offen" ist nicht „geschlossen". Ein Kontakt, der nichts meldet, meldet nichts;
 * daraus ein geschlossenes Fenster zu schließen, hieße raten.
 */
abstract readonly class WindowTrigger implements AutomationTrigger
{
    /**
     * Ob dieser Auslöser das offene Fenster meint.
     */
    abstract protected function open(): bool;

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch
    {
        $device = $input->deviceOf($automation->getTriggerDevice());

        if (null === $device || !$device->can(Capability::WindowRead)) {
            return TriggerMatch::missed('automation.observed.no_window_device');
        }

        if (!$input->knowsWindow($device)) {
            return TriggerMatch::missed('automation.observed.window_unknown', ['%device%' => $device->getName()]);
        }

        $values = ['%device%' => $device->getName()];

        $open = $this->open();

        return $input->isWindowOpen($device) === $open
            ? TriggerMatch::matched($open ? 'automation.observed.window_open' : 'automation.observed.window_closed', $values)
            : TriggerMatch::missed($open ? 'automation.observed.window_closed' : 'automation.observed.window_open', $values);
    }
}
