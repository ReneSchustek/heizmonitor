<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Eine Warteschlange, die nichts abarbeitet, sondern behält. Damit lässt sich prüfen, was
 * eine Stelle in Auftrag gibt — und was nicht.
 */
final class RecordingBus implements MessageBusInterface
{
    /** @var list<object> */
    private array $dispatched = [];

    /**
     * @param array<mixed> $stamps
     */
    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->dispatched[] = $message;

        return new Envelope($message);
    }

    /**
     * @return list<object>
     */
    public function dispatched(): array
    {
        return $this->dispatched;
    }
}
