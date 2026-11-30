<?php

declare(strict_types=1);

namespace App\Service\Operations;

use App\ValueObject\OperationReading;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Eine Prüfung über einen Bestandteil des Betriebs.
 *
 * Jede für sich aufrufbar. Wer wissen will, ob die Warteschlange läuft, soll nicht alle
 * anderen abwarten müssen — und eine Prüfung, die eine andere braucht, wäre keine.
 *
 * Sie urteilt selbst. Die Schwelle steht in den Einstellungen und nicht in der
 * Oberfläche: Was auffällig ist, hängt am Rechner, auf dem die Anwendung läuft.
 */
#[AutoconfigureTag('app.operation_check')]
interface OperationCheck
{
    /**
     * Der Bereich, über den diese Prüfung berichtet — zugleich der Stamm ihrer Texte.
     */
    public function key(): string;

    /**
     * Die Reihenfolge in der Übersicht. Kleiner steht weiter oben.
     */
    public function position(): int;

    public function inspect(): OperationReading;
}
