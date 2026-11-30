<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\InstallDemo;
use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use App\ValueObject\DemoRequest;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Erzeugt den Demo-Bestand im Hintergrund.
 *
 * Ein vorhandener Demo-Bestand wird zuerst entfernt. Zwei nebeneinander wären zweimal
 * dieselbe Wohnung, und niemand wüsste, welche die neue ist.
 */
#[AsMessageHandler]
final readonly class InstallDemoHandler
{
    public function __construct(
        private DemoInstaller $installer,
        private DemoRemoval $removal,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(InstallDemo $message): void
    {
        $this->removal->remove();
        $this->installer->install(DemoRequest::forDays($message->seed, $message->days, $this->clock->now()));
    }
}
