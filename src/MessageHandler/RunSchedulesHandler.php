<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RunSchedules;
use App\Service\ScheduleRunner;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Führt die fälligen Umschaltpunkte aus.
 *
 * Minütlich, weil ein Umschaltpunkt auf die Minute genau steht. Der Lauf ist billig, wenn
 * nichts fällig ist: Er liest die laufenden Pläne und findet keinen Punkt.
 */
#[AsMessageHandler]
#[WithMonologChannel('control')]
final readonly class RunSchedulesHandler
{
    public function __construct(
        private ScheduleRunner $runner,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RunSchedules $message): void
    {
        $switched = $this->runner->run();

        if ($switched > 0) {
            $this->logger->info('Zeitpläne ausgeführt: {switched} Umschaltungen.', ['switched' => $switched]);
        }
    }
}
