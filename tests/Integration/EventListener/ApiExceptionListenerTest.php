<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\EventListener\ApiExceptionListener;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\EventListener\ErrorListener;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Die Antwort der Schnittstelle beendet die Behandlung des Fehlers. Sie darf deshalb erst
 * entstehen, nachdem der Fehler protokolliert ist.
 */
#[CoversClass(ApiExceptionListener::class)]
final class ApiExceptionListenerTest extends KernelTestCase
{
    public function testTheErrorIsLoggedBeforeTheAnswerEndsTheHandling(): void
    {
        self::bootKernel();
        $dispatcher = static::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $order = [];

        foreach ($dispatcher->getListeners(KernelEvents::EXCEPTION) as $listener) {
            if (\is_array($listener) && \is_object($listener[0])) {
                $order[] = $listener[0]::class.'::'.$listener[1];
            }
        }

        $logging = array_search(ErrorListener::class.'::logKernelException', $order, true);
        $answering = array_search(ApiExceptionListener::class.'::__invoke', $order, true);

        self::assertIsInt($logging);
        self::assertIsInt($answering);
        self::assertGreaterThan($logging, $answering);
    }
}
