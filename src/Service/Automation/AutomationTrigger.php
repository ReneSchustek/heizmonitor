<?php

declare(strict_types=1);

namespace App\Service\Automation;

use App\Entity\Automation;
use App\Enum\AutomationTriggerKind;
use App\ValueObject\AutomationInput;
use App\ValueObject\TriggerMatch;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Ein Auslöser einer Automation.
 *
 * Er entscheidet, er handelt nicht. Was aus der Entscheidung wird, ist Sache des Laufs;
 * ein Auslöser, der selbst schaltete, ließe sich nicht als Probelauf ausführen.
 *
 * Ohne Datenbank prüfbar. Er bekommt seine Eingaben als Wertobjekt — damit lässt sich
 * jede Entscheidung von Hand nachvollziehen.
 *
 * Auch das Nichtzutreffen trägt eine Beobachtung. Wer wissen will, warum seine
 * Automation schweigt, findet die Antwort nur dort.
 */
#[AutoconfigureTag('app.automation_trigger')]
interface AutomationTrigger
{
    public function kind(): AutomationTriggerKind;

    public function evaluate(Automation $automation, AutomationInput $input): TriggerMatch;
}
