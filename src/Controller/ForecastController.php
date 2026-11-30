<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Repository\BillingPeriodRepository;
use App\Repository\UnitRepository;
use App\Service\ForecastReviewService;
use App\Service\ForecastService;
use App\Service\PropertyContext;
use App\ValueObject\Forecast;
use App\ValueObject\ForecastOverview;
use App\ValueObject\ForecastRange;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Hochrechnung auf das Ende der laufenden Abrechnungsperiode.
 *
 * Jede Zahl hier ist eine Prognose und sagt das an sich selbst — in der Oberfläche als
 * Wort neben dem Wert, im Export als eigene Spalte. Nicht als Fußnote: Eine Fußnote reist
 * nicht mit, wenn jemand eine Zeile aus einer Tabelle kopiert.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/hochrechnung')]
final class ForecastController extends AbstractController
{
    use ChecksProperty;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'forecast', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, BillingPeriodRepository $periods, ForecastService $forecasts): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'forecast.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $latest = $periods->findLatestFor($unit);

            $entries[] = [
                'unit' => $unit,
                'overview' => null === $latest ? null : $forecasts->forPeriod($latest),
            ];
        }

        return $this->render('forecast/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/{id}', name: 'forecast_period', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function period(BillingPeriod $period, PropertyContext $context, ForecastService $forecasts, ForecastReviewService $review): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('forecast/period.html.twig', [
            'period' => $period,
            'overview' => $forecasts->forPeriod($period),
            'review' => $review->forUnit($period->getUnit()),
        ]);
    }

    /**
     * Die Hochrechnung als Tabelle zum Weiterverarbeiten.
     *
     * Die Kennzeichnung ist eine eigene Spalte. In einer Tabellenkalkulation gibt es
     * keine Fußzeile und keinen Hinweistext daneben; wer eine Zeile herauskopiert, muss ihr
     * ansehen, dass sie eine Prognose ist.
     */
    #[Route('/{id}/tabelle', name: 'forecast_export', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function export(BillingPeriod $period, PropertyContext $context, ForecastService $forecasts): StreamedResponse
    {
        $this->assertProperty($period->getProperty(), $context);
        $overview = $forecasts->forPeriod($period);

        $response = new StreamedResponse(fn () => $this->writeCsv($overview));
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition('attachment', \sprintf('hochrechnung-%d.csv', $period->getId())),
        );

        return $response;
    }

    private function writeCsv(ForecastOverview $overview): void
    {
        $handle = fopen('php://output', 'wb');

        if (false === $handle) {
            return;
        }

        // Ein BOM, damit eine Tabellenkalkulation die Umlaute nicht zerlegt.
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, $this->header(), ';', '"', '');

        $this->writeRange($handle, $overview, $overview->unit);

        foreach ($overview->rooms as $range) {
            $this->writeRange($handle, $overview, $range);
        }

        fclose($handle);
    }

    /**
     * @return list<string>
     */
    private function header(): array
    {
        return array_map(
            fn (string $key): string => $this->translate('forecast.export.'.$key),
            ['period', 'scope', 'method', 'value', 'is_forecast', 'confidence', 'support_points', 'basis'],
        );
    }

    /**
     * @param resource $handle
     */
    private function writeRange($handle, ForecastOverview $overview, ForecastRange $range): void
    {
        $scope = $range->room?->getName() ?? $this->translate('forecast.export.whole_unit');

        foreach ($range->forecasts as $forecast) {
            fputcsv($handle, $this->row($overview, $scope, $forecast), ';', '"', '');
        }
    }

    /**
     * @return list<string>
     */
    private function row(ForecastOverview $overview, string $scope, Forecast $forecast): array
    {
        return [
            $overview->period->getName(),
            $scope,
            $this->translate($forecast->label()),
            $forecast->value->trimmed(),
            // Die Kennzeichnung als eigene Spalte, in Worten und nicht als Kreuz.
            $this->translate('forecast.export.forecast_marker'),
            $this->translate($forecast->confidence->label()),
            (string) $forecast->supportPoints,
            $this->translate($forecast->basis),
        ];
    }

    private function translate(string $key): string
    {
        return $this->translator->trans($key);
    }
}
