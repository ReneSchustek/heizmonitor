<?php

declare(strict_types=1);

namespace App\Service;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Erzeugt den QR-Code für die Authenticator-App — im eigenen Haus, nicht über einen
 * fremden Dienst.
 *
 * Wer den Code von außen zeichnen ließe, schickte das gemeinsame Geheimnis mit: Es steht
 * im Inhalt des Codes. Damit wäre der zweite Faktor bereits bei seiner Einrichtung
 * verloren.
 */
final readonly class QrCodeRenderer
{
    /** Kantenlänge in Pixeln; die Vorlage der Einrichtung zeigt das Bild in derselben Größe. */
    private const int SIZE = 220;

    public function render(string $content): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            data: $content,
            size: self::SIZE,
            margin: 0,
        ))->build()->getDataUri();
    }
}
