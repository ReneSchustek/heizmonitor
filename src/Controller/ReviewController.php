<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BillingPeriod;
use App\Repository\BillingPeriodRepository;
use App\Repository\UnitRepository;
use App\Service\BillingReview;
use App\Service\DivergenceAnalysis;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die maschinelle Prüfung einer Abrechnung.
 *
 * Sie rechnet und bewertet nicht. Ein Befund sagt, was rechnerisch nicht zueinander
 * passt — nicht, ob die Abrechnung falsch oder rechtswidrig ist.
 *
 * Der Bericht geht zum Abrechner. Deshalb muss er ohne diese Anwendung verständlich sein
 * und jede Zahl mit ihrer Fundstelle nennen.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/nachrechnen')]
final class ReviewController extends AbstractController
{
    use ChecksProperty;

    #[Route('', name: 'review', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, BillingPeriodRepository $periods, BillingReview $review): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'review.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $latest = $periods->findLatestFor($unit);

            $entries[] = ['unit' => $unit, 'report' => null === $latest ? null : $review->forPeriod($latest)];
        }

        return $this->render('review/index.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    #[Route('/{id}', name: 'review_period', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function period(BillingPeriod $period, PropertyContext $context, BillingReview $review): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('review/period.html.twig', [
            'period' => $period,
            'report' => $review->forPeriod($period),
        ]);
    }

    /**
     * Die druckbare Fassung — die Vorlage für eine Rückfrage beim Abrechner.
     *
     * Sie trägt die Gegenüberstellung aus der eigenen Messung als Anhang, sofern es eine
     * gibt: Wer eine Abrechnung anficht, legt am besten alles bei, was er selbst gemessen
     * hat.
     */
    #[Route('/{id}/bericht', name: 'review_report', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function report(BillingPeriod $period, PropertyContext $context, BillingReview $review, DivergenceAnalysis $divergence): Response
    {
        $this->assertProperty($period->getProperty(), $context);

        return $this->render('review/report.html.twig', [
            'period' => $period,
            'report' => $review->forPeriod($period),
            'divergence' => $divergence->forPeriod($period),
        ]);
    }
}
