<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Jede Aktion der Oberfläche, die POST annimmt, prüft eine Formularmarke.
 *
 * Eine vergessene Prüfung fällt niemandem auf. Das Formular funktioniert weiter — nur eben
 * auch von fremden Seiten aus. Statt je Controller eine Gegenprobe zu schreiben, die beim
 * nächsten Controller fehlt, hält dieser Wächter alle zugleich.
 *
 * Die Schnittstelle unter `Api/` ist ausgenommen. Sie meldet sich mit einem Token im Kopf
 * an und kennt keine Sitzung, die ein fremdes Formular ausnutzen könnte.
 *
 * Ohne Angabe der abgedeckten Klasse: Der Wächter ist Prüfwerkzeug und liegt unter `tests/`.
 */
final class FormTokenCoverageTest extends TestCase
{
    /**
     * Aktionen, die POST annehmen und deren Marke nicht im Controller geprüft wird — je mit Grund.
     */
    private const array EXCEPTIONS = [
        // Die Anmeldung beantwortet die Firewall, bevor der Controller läuft; sie prüft die
        // Marke selbst (`form_login.enable_csrf`).
        'SecurityController::login',
        // Beide nehmen POST nur für die Vorschau an: Sie zeichnen, was geschähe, und schreiben
        // nichts. Ausgeführt wird unter `…/senden`, und dort wird die Marke geprüft.
        'ControlController::index',
        'HeatingProfileController::apply',
    ];

    public function testEveryPostActionChecksAFormToken(): void
    {
        $findings = [];

        foreach ($this->controllers() as $class => $code) {
            foreach ((new FormTokenGuard())->findUnprotected($code) as $method) {
                $findings[] = $class.'::'.$method;
            }
        }

        self::assertSame([], array_values(array_diff($findings, self::EXCEPTIONS)), 'Diese Aktionen nehmen POST an, ohne eine Formularmarke zu prüfen.');
    }

    public function testEveryExceptionStillNamesAnExistingAction(): void
    {
        // Eine Ausnahme für eine Aktion, die es nicht mehr gibt, deckte eines Tages eine neue
        // gleichen Namens ohne Prüfung.
        $controllers = $this->controllers();

        foreach (self::EXCEPTIONS as $exception) {
            [$class, $method] = explode('::', $exception);

            self::assertArrayHasKey($class, $controllers, $exception);
            self::assertMatchesRegularExpression('/function\s+'.$method.'\s*\(/', $controllers[$class], $exception);
        }
    }

    public function testTheGuardWouldNoticeAnUnprotectedAction(): void
    {
        $code = <<<'PHP'
            final class Probe
            {
                #[Route('/probe', name: 'probe', methods: ['POST'])]
                public function change(Request $request): Response
                {
                    return $this->redirectToRoute('probe');
                }
            }
            PHP;

        self::assertSame(['change'], (new FormTokenGuard())->findUnprotected($code));
    }

    public function testTheGuardFollowsTheWayToTheForm(): void
    {
        $code = <<<'PHP'
            final class Probe
            {
                #[Route('/neu', name: 'probe_new', methods: ['GET', 'POST'])]
                public function create(Request $request): Response
                {
                    return $this->edit($request);
                }

                #[Route('/{id}/entfernen', name: 'probe_remove', methods: ['POST'])]
                public function remove(Request $request): Response
                {
                    $this->assertCsrfToken($request, 'probe_remove');

                    return $this->redirectToRoute('probe');
                }

                private function edit(Request $request): Response
                {
                    $form->handleRequest($request);

                    return $this->render('probe.html.twig');
                }
            }
            PHP;

        self::assertSame([], (new FormTokenGuard())->findUnprotected($code));
    }

    /**
     * Der Quelltext jedes Controllers der Oberfläche.
     *
     * @return array<string, string> Klassenname => Quelltext
     */
    private function controllers(): array
    {
        $controllers = [];

        foreach (glob(\dirname(__DIR__, 3).'/src/Controller/*.php') ?: [] as $file) {
            $controllers[basename($file, '.php')] = (string) file_get_contents($file);
        }

        self::assertNotSame([], $controllers, 'Es wurde kein Controller gefunden.');

        return $controllers;
    }
}
