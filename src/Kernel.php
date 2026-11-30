<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

/**
 * Der Einstiegspunkt der Anwendung.
 *
 * Die Zeitzone wird hier gesetzt und nicht in der `php.ini`. So laufen Webserver,
 * Konsole und Arbeiter der Warteschlange auf demselben Stand, gleich auf welcher Maschine
 * sie stehen — und gerechnet wird ausnahmslos in UTC.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // Vor `parent::boot()`, damit schon der Start des Frameworks in UTC rechnet.
        date_default_timezone_set('UTC');

        parent::boot();
    }

    /**
     * Erweiterungspunkt des Frameworks: begrenzt APP_ENV auf bekannte Werte, damit ein
     * Tippfehler beim Start auffällt statt still eine falsche Umgebung hochzufahren.
     *
     * @return list<string>
     */
    protected function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
