<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Baut die Aufnahme einer Abrechnungsseite aus Textzeilen — für Prüfungen der Erkennung.
 *
 * Die Prüfgrundlage entsteht hier und kommt nicht aus einem Archiv. Eine echte
 * Heizkostenabrechnung nennt Namen, Anschrift und Kundennummer; sie gehört in kein
 * Repository. Was die Erkennung können muss, lässt sich an einer nachgebauten Seite
 * zeigen — und die lässt sich zudem gezielt verändern.
 *
 * Gerendert wird groß und schwarz auf weiß. Eine Texterkennung braucht Höhe, nicht
 * Schönheit.
 */
final class BillingPhoto
{
    /** Die Schriftgröße — reichlich, damit die Erkennung nichts zu raten hat. */
    private const int SIZE = 34;

    /** Der Zeilenabstand in Bildpunkten, knapp das Doppelte der Schriftgröße. */
    private const int LINE_HEIGHT = 60;
    /** Der Rand ringsum, eine Zeilenhöhe breit. */
    private const int MARGIN = 60;
    private const int WIDTH = 1400;

    /**
     * Schriften, die in Frage kommen. Welche vorliegt, ist von Abbild zu Abbild
     * verschieden; keine davon vorauszusetzen ist der Unterschied zwischen einer Prüfung,
     * die überall läuft, und einer, die nur hier läuft.
     *
     * @var list<string>
     */
    private const array FONTS = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf',
        '/usr/share/fonts/opentype/urw-base35/NimbusSans-Regular.otf',
        '/usr/share/fonts/opentype/urw-base35/NimbusRoman-Regular.otf',
        '/usr/share/fonts/TTF/DejaVuSans.ttf',
    ];

    /**
     * Schreibt eine Aufnahme mit einer Zeile je Eintrag.
     *
     * @param list<string> $lines
     */
    public static function write(string $path, array $lines): void
    {
        $font = self::font();

        if (null === $font) {
            throw new \RuntimeException('Es liegt keine Schrift vor, mit der sich eine Aufnahme bauen ließe.');
        }

        $height = self::MARGIN * 2 + self::LINE_HEIGHT * max(1, \count($lines));
        $image = imagecreatetruecolor(self::WIDTH, $height);
        \assert(false !== $image);

        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $black = (int) imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, self::WIDTH, $height, $white);

        foreach ($lines as $index => $line) {
            imagettftext($image, self::SIZE, 0.0, self::MARGIN, self::MARGIN + self::LINE_HEIGHT * ($index + 1), $black, $font, $line);
        }

        imagejpeg($image, $path, 92);
    }

    /**
     * Ob sich hier überhaupt eine Aufnahme bauen lässt.
     */
    public static function isPossible(): bool
    {
        return \function_exists('imagettftext') && null !== self::font();
    }

    private static function font(): ?string
    {
        foreach (self::FONTS as $font) {
            if (is_file($font)) {
                return $font;
            }
        }

        return null;
    }
}
