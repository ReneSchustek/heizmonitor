<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RunOverrides;
use App\Service\OverrideRunner;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Beginnt und beendet fällige Auszeiten.
 *
 * Minütlich, weil Beginn und Ende auf die Minute genau angegeben werden. Der Lauf ist
 * billig, wenn nichts fällig ist: Er stellt drei Abfragen und findet nichts.
 */
#[AsMessageHandler]
#[WithMonologChannel('control')]
final readonly class RunOverridesHandler
{
    public function __construct(
        private OverrideRunner $runner,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RunOverrides $message): void
    {
        $done = $this->runner->run();

        if ($done > 0) {
            $this->logger->info('Auszeiten bearbeitet: {done}.', ['done' => $done]);
        }
    }
}
