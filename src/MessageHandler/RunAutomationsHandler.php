<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RunAutomations;
use App\Repository\PropertyRepository;
use App\Service\AutomationRunner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Wertet die Automationen jedes aktiven Objekts aus.
 *
 * Ein Objekt, das scheitert, hält die übrigen nicht auf. Die Automationen eines Hauses
 * gehen niemanden im anderen etwas an.
 */
#[AsMessageHandler]
final readonly class RunAutomationsHandler
{
    public function __construct(
        private PropertyRepository $properties,
        private AutomationRunner $runner,
    ) {
    }

    public function __invoke(RunAutomations $message): void
    {
        foreach ($this->properties->findActive() as $property) {
            $this->runner->run($property);
        }
    }
}
