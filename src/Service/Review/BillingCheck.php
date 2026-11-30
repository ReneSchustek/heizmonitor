<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\ValueObject\ReviewFinding;
use App\ValueObject\ReviewInput;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Eine Prüfung, die feststellt, ob die Zahlen einer Abrechnung zueinander passen.
 *
 * Sie rechnet, sie bewertet nicht. Ein Befund sagt „die Summe der Einzelpositionen
 * weicht um 12,40 € vom ausgewiesenen Gesamtbetrag ab". Er sagt nicht, dass die Abrechnung
 * falsch ist, und nennt keine Ursache. Beides festzustellen ist nicht Sache eines Programms
 * und stünde hinterher in einem Papier, das jemand einem Abrechner vorlegt.
 *
 * Was sich nicht prüfen lässt, wird gesagt. Fehlt eine Angabe, liefert die Prüfung einen
 * Hinweis mit dem Grund und keine stille Auskunft „in Ordnung".
 *
 * Ohne Datenbank prüfbar. Eine Regel bekommt ihre Eingaben als Wertobjekt; damit lässt
 * sich jeder Befund von Hand nachvollziehen.
 */
#[AutoconfigureTag('app.billing_check')]
interface BillingCheck
{
    /**
     * Der Schlüssel der Prüfung. Er steht im Bericht, in den Einstellungen und in der
     * Adresszeile und ändert sich nicht.
     */
    public function key(): string;

    /**
     * @return list<ReviewFinding> ein Ergebnis je geprüfter Aussage, auch das unauffällige
     */
    public function check(ReviewInput $input): array;
}
