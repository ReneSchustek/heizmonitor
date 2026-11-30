<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Property;
use App\Repository\PropertyRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Welches Objekt gerade gemeint ist.
 *
 * Der Einzelfall darf nicht durch Mandantenführung belastet werden. Wer genau ein
 * Objekt hat — und das ist der Normalfall — bekommt keine Auswahl zu sehen, keinen
 * Umschalter und keine Frage. Erst ab dem zweiten Objekt gibt es etwas zu wählen.
 *
 * Die Wahl liegt in der Sitzung und damit beim einzelnen Benutzer. Sie überdauert die
 * Abmeldung nicht; das wäre eine Spalte am Konto wert, sobald jemand sie vermisst.
 */
final readonly class PropertyContext
{
    private const string SESSION_KEY = 'property.selected';

    public function __construct(
        private PropertyRepository $properties,
        private RequestStack $requests,
    ) {
    }

    /**
     * @return list<Property>
     */
    public function available(): array
    {
        return $this->properties->findActive();
    }

    /**
     * Das Objekt, auf das sich die Anzeige bezieht — oder `null`, solange keines angelegt
     * ist. Eine leere Installation ist kein Fehler, sondern der erste Tag.
     */
    public function current(): ?Property
    {
        $available = $this->available();

        if ([] === $available) {
            return null;
        }

        $selected = $this->selectedId();

        foreach ($available as $property) {
            if ($property->getId() === $selected) {
                return $property;
            }
        }

        // Die gemerkte Wahl zeigt auf ein Objekt, das es nicht mehr gibt oder das
        // abgeschaltet wurde. Dann gilt das erste — und nicht gar keines.
        return $available[0];
    }

    public function select(Property $property): void
    {
        $this->session()?->set(self::SESSION_KEY, $property->getId());
    }

    /**
     * Ob es überhaupt etwas zu wählen gibt.
     */
    public function needsChoice(): bool
    {
        return \count($this->available()) > 1;
    }

    private function selectedId(): ?int
    {
        $selected = $this->session()?->get(self::SESSION_KEY);

        return \is_int($selected) ? $selected : null;
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requests->getCurrentRequest();

        return null !== $request && $request->hasSession() ? $request->getSession() : null;
    }
}
