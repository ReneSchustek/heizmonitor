<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ExecuteControlCommand;
use App\Repository\ControlCommandRepository;
use App\Service\ControlExecutor;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;

/**
 * Führt genau einen Steuerbefehl aus.
 *
 * Je Befehl eine Nachricht: Ein Gerät, das nicht antwortet, hält die übrigen nicht auf —
 * und ein Fehlschlag betrifft genau einen Raum, nicht die ganze Aktion.
 */
#[AsMessageHandler]
final readonly class ExecuteControlCommandHandler
{
    /** Millisekunden bis zum nächsten Versuch an einem belegten Gerät. Gewählter Richtwert. */
    private const int BUSY_DELAY = 5000;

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

        if (!$this->executor->execute($command)) {
            // Ohne diese Ausnahme gälte die Nachricht als erledigt, und der Befehl bliebe liegen.
            throw new RecoverableMessageHandlingException('Das Gerät ist gerade belegt.', retryDelay: self::BUSY_DELAY);
        }
    }
}
