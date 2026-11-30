<?php

declare(strict_types=1);

namespace App\Benchmarks;

use App\Entity\Property;
use App\Enum\PeriodPreset;
use App\Kernel;
use App\Repository\PropertyRepository;
use App\Service\Aggregation;
use App\Service\AnalysisPeriods;
use App\Service\DashboardOverview;
use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use App\ValueObject\DemoRequest;
use PhpBench\Attributes\AfterClassMethods;
use PhpBench\Attributes\BeforeClassMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\Revs;
use Psr\Container\ContainerInterface;

/**
 * Die teuersten Wege gegen einen Bestand echter Größe: die Startseite und die nächtliche Verdichtung.
 *
 * Der Bestand entsteht aus einem festen Startwert in der Testdatenbank, auf jedem Rechner derselbe
 * und ohne fremde Daten. Ein Jahr verteilt sich wie im Betrieb über die Zeit, während die Abfragen
 * nur den jüngsten Ausschnitt lesen. Danach wird er wieder entfernt.
 */
#[BeforeClassMethods('install')]
#[AfterClassMethods('remove')]
#[BeforeMethods('boot')]
final class DashboardBench
{
    private const int SEED = 1;

    private const int DAYS = 365;

    private ContainerInterface $container;

    private Property $property;

    public static function install(): void
    {
        $container = self::container();
        $container->get(DemoRemoval::class)->remove();
        $container->get(DemoInstaller::class)->install(DemoRequest::forDays(self::SEED, self::DAYS, new \DateTimeImmutable()));
    }

    public static function remove(): void
    {
        self::container()->get(DemoRemoval::class)->remove();
    }

    public function boot(): void
    {
        $this->container = self::container();
        $property = $this->container->get(PropertyRepository::class)->findOneBy([]);

        if (!$property instanceof Property) {
            throw new \RuntimeException('Der Messbestand fehlt.');
        }

        $this->property = $property;
    }

    #[Revs(1)]
    #[Iterations(3)]
    public function benchDashboardOverLastThirtyDays(): void
    {
        $period = $this->container->get(AnalysisPeriods::class)->of($this->property, PeriodPreset::Last30Days);
        $summary = $this->container->get(DashboardOverview::class)->of($this->property, $period);

        if ([] === $summary->metrics) {
            throw new \RuntimeException('Die Übersicht hat keine Kennzahl ergeben.');
        }
    }

    #[Revs(1)]
    #[Iterations(3)]
    public function benchDailyAggregation(): void
    {
        $yesterday = new \DateTimeImmutable('yesterday');

        if (0 === $this->container->get(Aggregation::class)->daily($this->property, $yesterday)) {
            throw new \RuntimeException('Die Verdichtung hat keine Zeile geschrieben.');
        }
    }

    private static function container(): ContainerInterface
    {
        $kernel = new Kernel('test', false);
        $kernel->boot();

        return $kernel->getContainer()->get('test.service_container');
    }
}
