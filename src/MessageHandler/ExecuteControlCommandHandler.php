<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ExecuteControlCommand;
use App\Repository\ControlCommandRepository;
use App\Service\ControlExecutor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Führt genau einen Steuerbefehl aus.
 *
 * Je Befehl eine Nachricht: Ein Gerät, das nicht antwortet, hält die übrigen nicht auf —
 * und ein Fehlschlag betrifft genau einen Raum, nicht die ganze Aktion.
 */
#[AsMessageHandler]
final readonly class ExecuteControlCommandHandler
{
    public function __construct(
        private ControlCommandRepository $commands,
        private ControlExecutor $executor,
    ) {
    }

    public function __invoke(ExecuteControlCommand $message): void
    {
        $command = $this->commands->find($message->commandId);

        if (null === $command) {
            // Zwischen Auftrag und Verarbeitung entfernt. Kein Fehler — es gibt nichts zu tun.
            return;
        }

        $this->executor->execute($command);
    }
}
