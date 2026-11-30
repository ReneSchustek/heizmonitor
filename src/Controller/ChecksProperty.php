<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Property;
use App\Service\PropertyContext;

/**
 * Der Nachweis, dass ein Datensatz zum gewählten Objekt gehört.
 *
 * Ein Datensatz eines anderen Objekts ist für diese Sitzung nicht vorhanden. Ohne diese
 * Prüfung genügte eine geratene Kennung in der Adresszeile, um in ein fremdes Objekt zu
 * sehen — die Zugriffsregel prüft die Rolle, nicht das Objekt.
 */
trait ChecksProperty
{
    private function assertProperty(Property $owner, PropertyContext $context): void
    {
        $current = $context->current();

        if (!$current instanceof Property || $current->getId() !== $owner->getId()) {
            throw $this->createNotFoundException();
        }
    }
}
