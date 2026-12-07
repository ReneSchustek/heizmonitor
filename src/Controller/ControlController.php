<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ControlCommandGroup;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlChoice;
use App\Enum\OperatingMode;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\DeviceGroupRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlPlanner;
use App\Service\ControlRollback;
use App\Service\HeatingControlService;
use App\Service\PropertyContext;
use App\ValueObject\ControlPlan;
use App\ValueObject\ControlResult;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mehrere Räume auf einmal verstellen — die Funktion, wegen der es die Anwendung gibt.
 *
 * Die Vorschau ist Pflicht. Ausgeführt wird erst nach ausdrücklicher Bestätigung: Eine
 * Aktion, die eine ganze Wohnung verstellt, soll niemand aus Versehen auslösen.
 *
 * Kein Steuerbefehl aus dem Controller heraus. Hier wird ausgewählt, angezeigt und
 * bestätigt; gesendet wird im Steuerungsdienst.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/steuerung')]
final class ControlController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ChoosesDevices;
    use KnowsTheUser;

    /**
     * So viele der letzten Aktionen stehen unter der Vorschau.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int LATEST = 5;

    #[Route('', name: 'control', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        ControlPlanner $planner,
        ControlCommandGroupRepository $actions,
    ): Response {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'control.title']);
        }

        $selected = $this->selectionOf($request, $property, $rooms, $devices, $groups);
        $chosen = $planner->devicesOf($selected['rooms'], $selected['devices'], $selected['groups']);

        return $this->render('control/index.html.twig', [
            'property' => $property,
            'rooms' => $rooms->findActiveFor($property),
            'groups' => $groups->findFor($property),
            'selection' => $selected,
            'plan' => $this->planOf($request, $planner, $property, $chosen),
            'choices' => ControlChoice::cases(),
            'chosen' => $this->choiceOf($request),
            'amount' => $request->request->get('betrag', '1'),
            'modes' => OperatingMode::cases(),
            'mode' => $this->modeOf($request),
            'latest' => $actions->findLatest($property, self::LATEST),
        ]);
    }

    /**
     * Führt eine bestätigte Vorschau aus.
     */
    #[Route('/senden', name: 'control_execute', methods: ['POST'])]
    public function execute(
        Request $request,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        ControlPlanner $planner,
        HeatingControlService $control,
        TranslatorInterface $translator,
    ): Response {
        $this->assertCsrfToken($request, 'control_execute');
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('control');
        }

        $selected = $this->selectionOf($request, $property, $rooms, $devices, $groups);
        $chosen = $planner->devicesOf($selected['rooms'], $selected['devices'], $selected['groups']);
        $result = $this->send($request, $planner, $control, $chosen, $translator);

        if (!$result->accepted) {
            $this->addFlash('error', $result->reason ?? 'control.refused.nothing_to_do');

            return $this->redirectToRoute('control');
        }

        return $this->redirectToRoute('control_result', ['id' => (int) $result->group?->getId()]);
    }

    /**
     * Das Ergebnis einer Aktion — mit Fortschritt, solange sie läuft.
     */
    #[Route('/ergebnis/{id}', name: 'control_result', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function result(int $id, ControlCommandGroupRepository $actions, PropertyContext $context, ControlRollback $rollback): Response
    {
        $group = $this->groupOf($id, $actions, $context);

        return $this->render('control/result.html.twig', [
            'group' => $group,
            'reversible' => $rollback->isAvailable($group),
        ]);
    }

    /**
     * Der Ausschnitt mit dem Ergebnis — für die Anzeige ohne Neuladen.
     */
    #[Route('/ergebnis/{id}/stand', name: 'control_result_state', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function state(int $id, ControlCommandGroupRepository $actions, PropertyContext $context, ControlRollback $rollback): Response
    {
        $group = $this->groupOf($id, $actions, $context);

        // Erst wenn die Aktion durch ist, hat der Rückweg einen Sinn — vorher gibt es
        // nichts zurückzunehmen, und die Abfrage an der Anlage wäre umsonst.
        return $this->render('control/_result.html.twig', [
            'group' => $group,
            'reversible' => $rollback->isAvailable($group),
        ]);
    }

    /**
     * Die Aktion aus der Adresse — sofern sie zum gewählten Objekt gehört.
     */
    private function groupOf(int $id, ControlCommandGroupRepository $actions, PropertyContext $context): ControlCommandGroup
    {
        $group = $actions->find($id) ?? throw $this->createNotFoundException();
        $this->assertProperty($group->getProperty(), $context);

        return $group;
    }

    /**
     * Sendet, was bestätigt wurde — die Betriebsart auf ihrem eigenen Weg.
     *
     * @param list<SmartHomeDevice> $chosen
     */
    private function send(Request $request, ControlPlanner $planner, HeatingControlService $control, array $chosen, TranslatorInterface $translator): ControlResult
    {
        $choice = $this->choiceOf($request);
        $reason = $this->reasonOf($choice, $translator);

        if ($choice->isMode()) {
            return $control->applyMode($chosen, $this->modeOf($request), $reason, $this->actor());
        }

        return $control->apply(
            // Die bestätigten Werte aus der Vorschau, nicht neu gerechnete: Was jemand
            // gesehen und bestätigt hat, wird gesendet.
            $planner->confirm($chosen, $this->confirmedOf($request), $choice->operation()),
            $choice->operation(),
            $reason,
            $this->actor(),
        );
    }

    /**
     * @param list<SmartHomeDevice> $chosen
     */
    private function planOf(Request $request, ControlPlanner $planner, Property $property, array $chosen): ControlPlan
    {
        $amount = (float) str_replace(',', '.', (string) $request->request->get('betrag', '1'));
        $choice = $this->choiceOf($request);

        return match ($choice) {
            ControlChoice::Relative => $planner->relative($property, $chosen, $amount),
            ControlChoice::Absolute, ControlChoice::Comfort, ControlChoice::Saving => $planner->absolute($property, $chosen, $amount, $choice->operation()),
            ControlChoice::Mode => $planner->mode($chosen, $this->modeOf($request)),
        };
    }

    private function choiceOf(Request $request): ControlChoice
    {
        return ControlChoice::tryFrom((string) $request->request->get('aktion', '')) ?? ControlChoice::Relative;
    }

    private function modeOf(Request $request): OperatingMode
    {
        return OperatingMode::tryFrom((string) $request->request->get('modus', '')) ?? OperatingMode::Automatic;
    }

    /**
     * Der Anlass, der im Protokoll steht.
     *
     * Er wird beim Schreiben übersetzt und nicht beim Lesen: Er hält fest, was jemand in
     * dem Augenblick getan hat, in dem er es tat — samt der Sprache, in der er es tat.
     */
    private function reasonOf(ControlChoice $choice, TranslatorInterface $translator): string
    {
        return $translator->trans('control.reason.manual', ['%choice%' => $translator->trans($choice->label())]);
    }
}
