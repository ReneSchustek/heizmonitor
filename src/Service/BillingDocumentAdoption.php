<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BillingDocument;
use App\Entity\BillingDocumentValue;
use App\Entity\BillingPeriod;
use App\Entity\Cost;
use App\Entity\CostCategory;
use App\Entity\User;
use App\Enum\BillingDocumentState;
use App\Enum\BillingField;
use App\Enum\CostKind;
use App\Repository\BillingDocumentRepository;
use App\Repository\CostCategoryRepository;
use App\ValueObject\AdoptionReport;
use App\ValueObject\Money;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Die Übernahme: Aus geprüften Angaben werden Kostenposten.
 *
 * Erst hier wird etwas wirksam. Bis zu diesem Aufruf hat ein Abrechnungsdokument keine
 * Wirkung auf die Abrechnung.
 *
 * Übernommen wird nur, was jemand bestätigt oder korrigiert hat. Ein offener Wert ist
 * einer, den noch niemand angesehen hat; solange auch nur einer offen ist, verweigert die
 * Übernahme den Dienst. Ein verworfener zählt nie.
 *
 * Aus Vorauszahlungen entsteht kein Abschlagssatz. Die Abrechnung nennt die Summe des
 * Zeitraums, die Anwendung führt den monatlichen Satz. Aus der einen die andere zu rechnen
 * hieße, eine Zahlung zu erfinden, die auf keinem Kontoauszug steht. Der Wert bleibt am
 * Dokument stehen und ist dort abzulesen.
 */
#[WithMonologChannel('app')]
final readonly class BillingDocumentAdoption
{
    public function __construct(
        private BillingDocumentRepository $documents,
        private CostCategoryRepository $categories,
        private BillingDocumentReview $review,
        private ReadingAdoption $readings,
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ob dieses Dokument übernommen werden kann.
     *
     * @return ?string Übersetzungsschlüssel des Grundes, oder `null`, wenn nichts dagegen spricht
     */
    public function refusalFor(BillingDocument $document): ?string
    {
        if (BillingDocumentState::Parsed !== $document->getState()) {
            return 'billing.document.refused.not_ready';
        }

        $period = $document->getPeriod();

        if (!$period instanceof BillingPeriod) {
            return 'billing.document.refused.no_period';
        }

        if ($period->isClosed()) {
            return 'billing.document.refused.period_locked';
        }

        $summary = $this->review->summaryOf($document);

        if (!$summary->isSettled()) {
            return 'billing.document.refused.open_values';
        }

        return $summary->isComplete() ? null : 'billing.document.refused.missing';
    }

    /**
     * Erzeugt aus den geprüften Angaben, was daraus zu erzeugen ist.
     *
     * @throws \LogicException wenn das Dokument gar nicht übernommen werden darf — der
     *                         Aufrufer fragt vorher `refusalFor()`
     */
    public function adopt(BillingDocument $document, ?User $user): AdoptionReport
    {
        $refusal = $this->refusalFor($document);

        if (null !== $refusal) {
            throw new \LogicException(\sprintf('Das Dokument lässt sich nicht übernehmen: %s', $refusal));
        }

        $period = $document->getPeriod();
        \assert($period instanceof BillingPeriod);

        $created = 0;
        $kept = 0;
        /** @var array<string, BillingField> $withoutCategory */
        $withoutCategory = [];

        foreach ($document->getValues() as $value) {
            if (!$value->counts()) {
                continue;
            }

            $kind = $value->getField()->costKind();
            $amount = null === $kind ? null : $this->amountOf($value, $period);

            if (null === $amount) {
                ++$kept;

                continue;
            }

            $category = $this->categoryFor($period, $kind);

            if (!$category instanceof CostCategory) {
                $withoutCategory[$value->getField()->value] = $value->getField();

                continue;
            }

            $this->manager->persist($this->costFrom($period, $category, $value, $amount));
            ++$created;
        }

        // Erst die Kosten, dann die Ablesungen: Beide hängen an denselben geprüften Angaben
        // und entstehen in derselben Schreibrunde. Ein Dokument, das als übernommen
        // dastünde, während die Hälfte des Erzeugten fehlt, wäre schlimmer als eines, das
        // gar nicht übernommen wurde.
        $harvest = $this->readings->adopt($document, $period);

        $document->adopt($this->clock->now(), $user);
        $this->documents->save($document);

        $report = new AdoptionReport(
            $created,
            array_values($withoutCategory),
            $kept,
            $harvest->devicesCreated,
            $harvest->readingsCreated,
            $harvest->readingsSkipped,
        );

        $this->logger->info('Ein Abrechnungsdokument wurde übernommen.', [
            'document' => $document->getId(),
            'costs' => $report->costsCreated,
            'without_category' => \count($report->withoutCategory),
            'devices' => $report->devicesCreated,
            'readings' => $report->readingsCreated,
        ]);

        return $report;
    }

    private function costFrom(BillingPeriod $period, CostCategory $category, BillingDocumentValue $value, Money $amount): Cost
    {
        $cost = new Cost($period, $category, $category->getName(), $amount);
        // Die Bindung an die Fundstelle setzt zugleich die Herkunft: Von hier führt der Weg
        // zurück bis zur Seite im Original.
        $cost->setSource($value);

        return $cost;
    }

    /**
     * Der Betrag dieser Angabe — oder nichts, wenn sie keiner ist.
     */
    private function amountOf(BillingDocumentValue $value, BillingPeriod $period): ?Money
    {
        $raw = $value->effectiveValue();

        if (null === $raw) {
            return null;
        }

        try {
            return Money::of($raw, $period->getProperty()->getCurrency());
        } catch (\InvalidArgumentException) {
            // Geprüft wurde bei der Eingabe; hier steht trotzdem eine Zahl, mit der sich
            // nicht rechnen lässt. Sie wird nicht zum Posten und bleibt am Dokument.
            return null;
        }
    }

    /**
     * Die Kostenart, unter der ein Betrag dieser Art gebucht wird.
     *
     * Angelegt wird keine: Welche Positionen ein Haushalt führt, entscheidet er selbst —
     * eine vom Import erfundene Kostenart stünde danach in seiner Liste, ohne dass er sie
     * gewollt hätte.
     */
    private function categoryFor(BillingPeriod $period, CostKind $kind): ?CostCategory
    {
        foreach ($this->categories->findActiveFor($period->getProperty()) as $category) {
            if ($category->getKind() === $kind) {
                return $category;
            }
        }

        return null;
    }
}
