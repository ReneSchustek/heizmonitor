<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Holt einen Dienst aus dem Testcontainer und sagt der statischen Analyse, was es ist.
 */
trait UsesServices
{
    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
