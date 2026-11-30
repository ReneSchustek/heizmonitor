<?php

declare(strict_types=1);

namespace App\Tests\Coverage;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Jede Schaltfläche der Oberfläche wird von der Prüfstrecke mindestens einmal gedrückt.
 *
 * Eine Seite, die sich öffnen lässt, sagt nichts darüber, ob die Schaltfläche darauf tut,
 * was sie verspricht. Ohne diese Prüfung wären die Seiten geprüft, nicht jede Handlung
 * dahinter.
 *
 * Gemessen wird an dem, was der Lauf tatsächlich getroffen hat, nicht an dem, was im
 * Quelltext der Prüfungen steht. `submitForm('Sicherung anlegen')` löst `backup_create`
 * aus, ohne die Adresse je zu nennen; eine Textsuche hielte die Handlung für ungeprüft.
 *
 * Diese Prüfung läuft in einer eigenen Strecke nach den anderen. Sie misst, was die
 * anderen ausgelöst haben, und hat allein keinen Sinn.
 */
final class ActionCoverageTest extends KernelTestCase
{
    /**
     * Handlungen, die kein Controller beantwortet — und die deshalb keine Mitschrift
     * erzeugen, obwohl die Prüfstrecke sie auslöst.
     *
     * @var array<string, string>
     */
    private const array ANSWERED_BEFORE_THE_CONTROLLER = [
        'security_login' => 'Die Firewall beantwortet die Anmeldung, bevor ein Controller fällt. Geprüft in SecurityControllerTest.',
        '2fa_login' => 'Ebenso der zweite Faktor. Geprüft in TwoFactorControllerTest.',
        'webauthn.controller.security.main.request.options' => 'Route des Passkey-Pakets, von dessen eigenem Controller beantwortet.',
        'webauthn.controller.security.main.request.result' => 'Ebenso.',
    ];

    public function testEveryActionOfTheInterfaceIsTriggeredAtLeastOnce(): void
    {
        $recorded = $this->recorded();
        $untouched = [];

        foreach ($this->writingRoutes() as $name => $path) {
            if (isset(self::ANSWERED_BEFORE_THE_CONTROLLER[$name])) {
                continue;
            }

            if (!isset($recorded[$name])) {
                $untouched[] = $name.'  '.$path;
            }
        }

        self::assertSame([], $untouched, \sprintf(
            "%d Handlungen hat kein Lauf der Prüfstrecke je ausgelöst:\n%s",
            \count($untouched),
            implode("\n", $untouched)
        ));
    }

    /**
     * Die Ausnahmeliste steht namentlich und altert mit. Verschwindet eine Route, bleibt
     * sonst ein Eintrag zurück, den niemand mehr zuordnen kann.
     */
    public function testEveryExceptionStillNamesAnExistingRoute(): void
    {
        $known = self::getContainer()->get(RouterInterface::class)->getRouteCollection();

        foreach (self::ANSWERED_BEFORE_THE_CONTROLLER as $name => $reason) {
            self::assertNotNull($known->get($name), \sprintf(
                'Die Ausnahme „%s" nennt eine Route, die es nicht mehr gibt: %s',
                $name,
                $reason
            ));
        }
    }

    /**
     * Jede Route, hinter der eine Schaltfläche stehen kann: alles, was schreibt.
     *
     * @return array<string, string> Name der Route auf ihren Pfad
     */
    private function writingRoutes(): array
    {
        self::bootKernel();

        $writing = [];

        /** @var Route $route */
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, '_')) {
                continue;
            }

            $methods = $route->getMethods();
            if ([] === array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }

            $writing[$name] = $route->getPath();
        }

        ksort($writing);

        return $writing;
    }

    /**
     * @return array<string, true> Namen der Routen, die der Lauf schreibend getroffen hat
     */
    private function recorded(): array
    {
        $file = self::bootKernel()->getProjectDir().'/var/route-hits.txt';

        self::assertFileExists($file, 'Die Mitschrift fehlt. Diese Prüfung misst einen vollen Lauf und läuft nicht für sich allein.');

        // Eine Mitschrift von gestern beantwortet die Frage von heute nicht. Sie entsteht
        // beim ersten Aufruf des Laufs; ist sie älter als der Prozess, lief nur diese
        // Strecke — und dann misst sie nichts.
        self::assertGreaterThanOrEqual(
            (int) $_SERVER['REQUEST_TIME'],
            (int) filemtime($file),
            'Die Mitschrift stammt aus einem früheren Lauf. Diese Prüfung misst einen vollen Lauf und läuft nicht für sich allein.'
        );

        $hits = [];

        foreach (file($file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$method, $name] = explode(' ', $line, 2);

            if (\in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $hits[$name] = true;
            }
        }

        return $hits;
    }
}
