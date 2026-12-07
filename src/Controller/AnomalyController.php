<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Anomaly;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\AnomalyState;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use App\Repository\RoomRepository;
use App\Service\AnomalyOverview;
use App\Service\AnomalyScan;
use App\Service\PropertyContext;
use App\ValueObject\AnomalyFilter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Übersicht über das, was nicht stimmt.
 *
 * Jeder Hinweis nennt Beobachtung, Zahl und Schwelle. „Bad wurde von 08:12 bis 12:40
 * durchgehend beheizt (4 h 28 min, Schwelle 4 h)" ist eine Auskunft; „Auffälligkeit im Bad"
 * zwingt zum Nachsehen — und beim nächsten Mal sieht niemand mehr nach.
 *
 * Erledigt und verworfen sind zwei Dinge. Erledigt heißt: Es wurde etwas getan.
 * Verworfen heißt: Der Hinweis war für diesen Fall keiner — und dann schweigt die Anwendung
 * dazu eine Weile.
 *
 * Gelöscht wird nichts. Was einmal auffiel, bleibt nachlesbar; ein Hinweis, den man
 * wegwerfen kann, war hinterher nie da. Die Stellschrauben stehen stattdessen im Regelwerk.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/hinweise')]
final class AnomalyController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    /**
     * Die Zeiträume, die die Übersicht anbietet — 0 heißt „alles".
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const array RANGES = [7, 30, 90, 365, 0];

    /** Eine Notiz ist ein Satz zum Hinweis, kein Dokument. */
    private const int MAXIMUM_NOTE_LENGTH = 500;

    public function __construct(
        private readonly AnomalyRepository $anomalies,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'anomalies', methods: ['GET'])]
    public function index(Request $request, PropertyContext $context, AnomalyOverview $overview, RoomRepository $rooms): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'anomaly.title']);
        }

        $filter = $this->filterFrom($request, $rooms, $property);

        return $this->render('anomaly/index.html.twig', [
            'property' => $property,
            'filter' => $filter,
            'summary' => $overview->summarise($property, $filter),
            'rooms' => $rooms->findFor($property),
            'states' => AnomalyState::cases(),
            'severities' => FindingSeverity::byWeight(),
            'ranges' => self::RANGES,
        ]);
    }

    /**
     * Zur Kenntnis genommen — gesehen, aber noch nichts getan.
     */
    #[Route('/{id}/kenntnis', name: 'anomaly_acknowledge', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acknowledge(Request $request, Anomaly $anomaly, PropertyContext $context): Response
    {
        return $this->handle($request, $anomaly, $context, 'anomaly_state', static function (
            Anomaly $found,
            \DateTimeImmutable $moment,
            ?User $user,
            ?string $note,
        ): void {
            $found->acknowledge($moment, $user, $note);
        });
    }

    #[Route('/{id}/erledigt', name: 'anomaly_resolve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolve(Request $request, Anomaly $anomaly, PropertyContext $context): Response
    {
        return $this->handle($request, $anomaly, $context, 'anomaly_state', static function (
            Anomaly $found,
            \DateTimeImmutable $moment,
            ?User $user,
            ?string $note,
        ): void {
            $found->resolve($moment, $user, $note);
        });
    }

    /**
     * Verworfen — der Hinweis war für diesen Fall keiner.
     */
    #[Route('/{id}/verwerfen', name: 'anomaly_dismiss', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dismiss(Request $request, Anomaly $anomaly, PropertyContext $context): Response
    {
        return $this->handle($request, $anomaly, $context, 'anomaly_state', static function (
            Anomaly $found,
            \DateTimeImmutable $moment,
            ?User $user,
            ?string $note,
        ): void {
            $found->dismiss($moment, $user, $note);
        });
    }

    /**
     * Ein Prüflauf von Hand — für den Fall, dass jemand nicht bis zur Nacht warten will.
     */
    #[Route('/lauf', name: 'anomaly_scan', methods: ['POST'])]
    public function scan(Request $request, PropertyContext $context, AnomalyScan $scan, TranslatorInterface $translator): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('anomalies');
        }

        $this->assertCsrfToken($request, 'anomaly_scan');

        // Ausformuliert, weil die Zahl erst hier feststeht — die Meldungsleiste gibt
        // unverändert durch, was der Übersetzer nicht als Schlüssel kennt.
        $created = $scan->run($property);
        $this->addFlash('success', $translator->trans('anomaly.scanned', ['%count%' => $created]));

        return $this->redirectToRoute('anomalies');
    }

    /**
     * Setzt einen Zustand — Marke prüfen, Objekt prüfen, Bemerkung übernehmen, sichern.
     *
     * @param \Closure(Anomaly, \DateTimeImmutable, ?User, ?string): void $change
     */
    private function handle(
        Request $request,
        Anomaly $anomaly,
        PropertyContext $context,
        string $token,
        \Closure $change,
    ): Response {
        $this->assertProperty($anomaly->getProperty(), $context);
        $this->assertCsrfToken($request, $token);

        $user = $this->getUser();
        $change(
            $anomaly,
            $this->clock->now(),
            $user instanceof User ? $user : null,
            mb_substr($request->request->getString('note'), 0, self::MAXIMUM_NOTE_LENGTH),
        );
        $this->anomalies->save($anomaly);
        $this->addFlash('success', 'anomaly.state_saved');

        return $this->redirectToRoute('anomalies');
    }

    /**
     * Liest den Filter aus der Adresse — und nimmt nur an, was es gibt.
     *
     * Ein Raum eines fremden Objekts wird verworfen, nicht gemeldet. Eine geratene
     * Kennung darf nicht verraten, dass es sie gibt.
     */
    private function filterFrom(Request $request, RoomRepository $rooms, Property $property): AnomalyFilter
    {
        $days = $request->query->getInt('tage', AnomalyFilter::DEFAULT_DAYS);
        $roomId = $request->query->getInt('raum');
        $room = $roomId > 0 ? $rooms->find($roomId) : null;
        $ownRoom = $room instanceof Room && $room->getProperty()->getId() === $property->getId();

        return new AnomalyFilter(
            AnomalyState::tryFrom($request->query->getString('zustand')),
            FindingSeverity::tryFrom($request->query->getString('grad')),
            $ownRoom ? $room : null,
            \in_array($days, self::RANGES, true) ? $days : AnomalyFilter::DEFAULT_DAYS,
        );
    }
}
