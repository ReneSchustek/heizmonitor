<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\Property;
use App\Enum\NotificationState;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Repository\NotificationRuleRepository;
use App\Service\NotificationDispatcher;
use App\Service\NotificationPlanner;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Warteschlange des Versands.
 *
 * Man muss sehen können, dass etwas hängt. Eine Nachricht, die nicht ankommt, meldet
 * sich nicht von selbst; deshalb steht die Schlange in der Oberfläche und nicht nur im
 * Protokoll.
 *
 * Eine gescheiterte Nachricht bleibt und lässt sich erneut versenden. Wer den Server
 * repariert hat, will sie hinausschicken und nicht neu schreiben.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/benachrichtigungen')]
final class NotificationController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'notifications', methods: ['GET'])]
    public function index(
        Request $request,
        PropertyContext $context,
        NotificationChannelRepository $channels,
        NotificationRuleRepository $rules,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'notification.title']);
        }

        $state = NotificationState::tryFrom($request->query->getString('zustand'));
        $page = max(1, $request->query->getInt('seite', 1));
        $total = $this->notifications->countForProperty($property, $state);

        return $this->render('notification/index.html.twig', [
            'property' => $property,
            'state' => $state,
            'states' => NotificationState::cases(),
            'notifications' => $this->notifications->findForProperty($property, $state, $page),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / NotificationRepository::PAGE_SIZE)),
            'total' => $total,
            'counts' => $this->countsFor($property),
            'channels' => $channels->findForProperty($property),
            'rules' => $rules->findForProperty($property),
            'now' => $this->clock->now(),
        ]);
    }

    /**
     * Stellt eine gescheiterte Nachricht wieder in die Schlange.
     */
    #[Route('/{id}/erneut', name: 'notification_retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(Request $request, Notification $notification, PropertyContext $context): Response
    {
        $this->assertProperty($notification->getProperty(), $context);
        $this->assertCsrfToken($request, 'notification_retry');

        $notification->retry($this->clock->now());
        $this->notifications->save($notification);
        $this->addFlash('success', 'notification.retried');

        return $this->redirectToRoute('notifications');
    }

    /**
     * Ein Versandlauf von Hand — für den Fall, dass jemand nicht auf den Takt warten will.
     */
    #[Route('/versenden', name: 'notification_dispatch', methods: ['POST'])]
    public function dispatch(
        Request $request,
        NotificationDispatcher $dispatcher,
        TranslatorInterface $translator,
    ): Response {
        $this->assertCsrfToken($request, 'notification_dispatch');

        // Teilfehler als Teilfehler: „4 zugestellt, 1 fehlgeschlagen" ist eine Auskunft.
        $result = $dispatcher->dispatch();
        $this->addFlash(0 === $result->failed ? 'success' : 'warn', $translator->trans('notification.dispatched', [
            '%sent%' => $result->sent,
            '%failed%' => $result->failed,
        ]));

        return $this->redirectToRoute('notifications');
    }

    /**
     * Ein Planungslauf von Hand.
     */
    #[Route('/planen', name: 'notification_plan', methods: ['POST'])]
    public function plan(
        Request $request,
        PropertyContext $context,
        NotificationPlanner $planner,
        TranslatorInterface $translator,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('notifications');
        }

        $this->assertCsrfToken($request, 'notification_plan');

        $planned = $planner->plan($property);
        $this->addFlash('success', $translator->trans('notification.planned', ['%count%' => $planned]));

        return $this->redirectToRoute('notifications');
    }

    /**
     * Die Verteilung auf die Zustände — die Zahl vor der Liste.
     *
     * @return array<string, int>
     */
    private function countsFor(Property $property): array
    {
        $counts = [];

        foreach (NotificationState::cases() as $state) {
            $counts[$state->value] = $this->notifications->countByState($property, $state);
        }

        return $counts;
    }
}
