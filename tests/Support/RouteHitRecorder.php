<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * Schreibt mit, welche Route ein Lauf der Prüfstrecke getroffen hat.
 *
 * Ohne Mitschrift lässt sich nur raten, welche Schaltfläche je gedrückt wurde. Aus dem
 * Quelltext der Prüfungen ist es nicht zu lesen: `submitForm('Sicherung anlegen')` trifft
 * `backup_create`, ohne die Adresse je zu nennen. Wer statt zu messen den Text durchsucht,
 * hält geprüfte Handlungen für ungeprüft und übersieht die echten Lücken zwischen dem Lärm.
 *
 * Sie liegt in der Prüfstrecke und nicht in der Anwendung: Was im Betrieb mitschreibt, was
 * jemand angeklickt hat, ist ein Protokoll — und dafür gibt es das Änderungsprotokoll.
 */
final class RouteHitRecorder
{
    /**
     * Die erste Mitschrift eines Laufs beginnt die Datei neu. Sonst zählte der Wächter die
     * Treffer des vorigen Laufs mit und übersähe genau die Lücke, die gerade entstanden ist.
     *
     * Der Wert steht statisch, weil jede Prüfung ihren eigenen Behälter baut. Ein Feld des
     * Objekts wäre bei jeder Prüfung wieder falsch, und die Datei enthielte am Ende nur die
     * Treffer der letzten.
     */
    private static bool $started = false;

    public function __construct(private readonly string $file)
    {
    }

    public function __invoke(ControllerEvent $event): void
    {
        $route = $event->getRequest()->attributes->get('_route');
        if (!\is_string($route) || '' === $route) {
            return;
        }

        $line = $event->getRequest()->getMethod().' '.$route."\n";

        if (!self::$started) {
            self::$started = true;
            file_put_contents($this->file, $line);

            return;
        }

        file_put_contents($this->file, $line, \FILE_APPEND);
    }
}
