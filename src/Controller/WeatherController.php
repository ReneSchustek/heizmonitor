<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UnitRepository;
use App\Repository\WeatherMeasurementRepository;
use App\Service\DegreeDayAnalysis;
use App\Service\PropertyContext;
use App\Service\WeatherService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Das Wetter und die Heizgradtage.
 *
 * Wetter ist optional. Ohne hinterlegten Ort zeigt die Seite den Weg zur Einrichtung und
 * keine Zahl. Eine Vorgabe-Außentemperatur oder eine Herleitung aus Innentemperaturen gibt
 * es nicht: Was die Anwendung selbst misst, ist die Wirkung des Heizens und nicht das
 * Wetter draußen.
 *
 * Verfahren und Grenzwerte stehen an der Auswertung. Zwei Zahlen aus verschiedenen
 * Heizgrenzen sind nicht vergleichbar.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/wetter')]
final class WeatherController extends AbstractController
{
    /**
     * So viele Tage zeigt der Verlauf — ein Blick auf die zurückliegende Heizsaison.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int RECENT_DAYS = 120;

    #[Route('', name: 'weather', methods: ['GET'])]
    public function index(
        PropertyContext $context,
        UnitRepository $units,
        WeatherService $weather,
        WeatherMeasurementRepository $measurements,
        DegreeDayAnalysis $analysis,
        ClockInterface $clock,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'weather.title']);
        }

        $today = $clock->now()->setTimezone(new \DateTimeZone($property->getTimezone()))->setTime(0, 0);

        return $this->render('weather/index.html.twig', [
            'property' => $property,
            'recent' => $weather->between($property, $today->modify(\sprintf('-%d days', self::RECENT_DAYS)), $today),
            'latest' => $measurements->findLatest($property),
            'stored' => $measurements->countFor($property),
            'tables' => array_map($analysis->forUnit(...), $units->findFor($property)),
        ]);
    }
}
