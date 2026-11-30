<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ControlCommandGroup;
use App\Enum\ControlGroupState;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\RoomRepository;
use App\Repository\UserRepository;
use App\Service\AnalysisPeriods;
use App\Service\ControlRollback;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Der Verlauf aller Steueraktionen — und die Rücknahme.
 *
 * Die Historie ist nicht löschbar. Es gibt keine Schaltfläche und keine Adresse dafür:
 * Eine Historie, die sich bereinigen lässt, belegt nichts.
 *
 * Sie beantwortet die Frage, die sich beim Vergleich mit einer Abrechnung stellt: Warum hat
 * sich das Heizverhalten verändert? Ein Verbrauchssprung erklärt sich oft aus einer Aktion,
 * die man vergessen hat.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/steuerung/verlauf')]
final class ControlHistoryController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use KnowsTheUser;

    #[Route('', name: 'control_history', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        AnalysisPeriods $periods,
        ControlCommandGroupRepository $groups,
        RoomRepository $rooms,
        UserRepository $users,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'control_history.title']);
        }

        /** @var array<string, mixed> $query */
        $query = $request->query->all();
        $period = $periods->fromQuery($property, $query);
        $filter = $this->filterOf($query);

        return $this->render('control_history/index.html.twig', [
            'property' => $property,
            'period' => $period,
            'filter' => $filter,
            'rooms' => $rooms->findActiveFor($property),
            'users' => $users->findAll(),
            'states' => ControlGroupState::cases(),
            'groups' => $groups->findHistory($property, $period, $filter),
        ]);
    }

    #[Route('/{id}', name: 'control_history_detail', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(ControlCommandGroup $group, ControlRollback $rollback, PropertyContext $context): Response
    {
        $this->assertProperty($group->getProperty(), $context);

        return $this->render('control_history/detail.html.twig', [
            'group' => $group,
            'reversible' => $rollback->isAvailable($group),
            // Die Vorschau entsteht nur, wenn eine Rücknahme überhaupt möglich ist: Sie
            // liest den aktuellen Stand an der Anlage, und das kostet einen Aufruf.
            'plan' => $rollback->isAvailable($group) ? $rollback->plan($group) : null,
        ]);
    }

    #[Route('/{id}/wiederherstellen', name: 'control_history_rollback', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rollback(Request $request, ControlCommandGroup $group, ControlRollback $rollback, PropertyContext $context, TranslatorInterface $translator): Response
    {
        $this->assertProperty($group->getProperty(), $context);
        $this->assertCsrfToken($request, 'control_rollback');

        $result = $rollback->apply(
            $rollback->plan($group),
            $translator->trans('control.reason.rollback', ['%number%' => (int) $group->getId()]),
            $this->actor(),
        );

        if (!$result->accepted) {
            $this->addFlash('error', $result->reason ?? 'control.refused.not_reversible');

            return $this->redirectToRoute('control_history_detail', ['id' => (int) $group->getId()]);
        }

        return $this->redirectToRoute('control_result', ['id' => (int) $result->group?->getId()]);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{room: ?int, device: ?int, actor: ?int, state: ?string}
     */
    private function filterOf(array $query): array
    {
        $state = \is_string($query['ergebnis'] ?? null) ? $query['ergebnis'] : null;

        return [
            'room' => $this->number($query['raum'] ?? null),
            'device' => $this->number($query['technik'] ?? null),
            'actor' => $this->number($query['urheber'] ?? null),
            'state' => null !== $state && null !== ControlGroupState::tryFrom($state) ? $state : null,
        ];
    }

    private function number(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
