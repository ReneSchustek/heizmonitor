<?php

declare(strict_types=1);

namespace App\Port;

use App\Enum\DocumentTextOrigin;
use App\Port\Exception\IntegrationException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Der Text eines Abrechnungsdokuments — Seite für Seite.
 *
 * Der Auswerter erfährt nicht, woher sein Text kam. Wüsste er es, wanderten zwei
 * Formfragen in seine Muster: die saubere Schreibweise eines PDF und die zerfranste einer
 * Erkennung. Er bekommt Seitentext und sonst nichts.
 *
 * Welche Quelle zuständig ist, entscheidet der Inhalt. Wie eine Datei heißt, sagt nichts
 * darüber, was in ihr steht — dieselbe Regel gilt schon beim Ablegen.
 */
#[AutoconfigureTag('app.document_text_source')]
interface DocumentTextSourceInterface
{
    /**
     * Ob diese Quelle mit der Datei etwas anfangen kann.
     */
    public function supports(string $path): bool;

    /**
     * Der Text der Datei, eine Zeichenkette je Seite — Seite 1 an Position 0.
     *
     * @return list<string>
     *
     * @throws IntegrationException
     */
    public function pages(string $path, int $timeout): array;

    /**
     * Ob der Text gelesen oder erkannt wurde. Die Antwort hängt an jedem Wert, der daraus
     * entsteht.
     */
    public function origin(): DocumentTextOrigin;
}
