<?php

declare(strict_types=1);

namespace App\Port;

use App\Port\Dto\ParsedValue;
use App\Port\Exception\IntegrationException;
use App\ValueObject\DocumentPage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Das Auslesen einer Abrechnung.
 *
 * Jeder erkannte Wert nennt seine Fundstelle. Ohne sie ließe sich später nicht
 * nachvollziehen, woher eine Zahl kommt — und eine Abrechnung ist genau der Fall, in dem
 * jemand das wissen will.
 */
#[AutoconfigureTag('app.billing_document_parser')]
interface BillingDocumentParserInterface extends Provider
{
    /**
     * Ob dieser Leser mit dem Beleg etwas anfangen kann.
     *
     * Geprüft wird der Text und nicht der Dateiname: Ein Name sagt nichts darüber, wer die
     * Abrechnung erstellt hat.
     *
     * @param list<DocumentPage> $pages
     */
    public function supports(array $pages): bool;

    /**
     * Liest den Beleg aus.
     *
     * Der Auswerter fasst keine Datei an. Er bekommt Seitentext; ob der aus einem PDF
     * kam oder aus einer Texterkennung, steht an der Seite und nicht in seinen Mustern.
     *
     * @param list<DocumentPage> $pages
     *
     * @return list<ParsedValue> was gefunden wurde, jeweils mit Fundstelle; was nicht
     *                           gefunden wurde, fehlt — geraten wird nichts
     *
     * @throws IntegrationException
     */
    public function parse(array $pages): array;
}
