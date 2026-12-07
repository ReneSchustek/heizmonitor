<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\HeatingProfile;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlOperation;
use App\Enum\QuickStep;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingProfileRepository;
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
 * Die häufigsten Handgriffe von der Startseite aus.
 *
 * Der Weg wird kürzer, nicht unsicherer. Was entfällt, ist das Suchen der
 * Auswahlmaske — nicht die Vorschau. Jede Schnellaktion zeigt dieselbe Vorschau wie die
 * Steuerung und führt ohne Bestätigung nichts aus.
 *
 * Kein eigener Weg in die Wohnung. Geplant wird mit `ControlPlanner`, gesendet mit
 * `HeatingControlService` — dieselben Dienste, dieselbe Historie, dieselbe Rücknahme. Ein
 * zweiter, kürzerer Weg wäre genau der, den später niemand im Protokoll wiederfindet.
 *
 * Ohne Auswahl sind alle Zimmer gemeint. Die Leiste sagt das vorher und nennt die Zahl;
 * eine stille Voreinstellung, die eine ganze Wohnung verstellt, wäre eine Überraschung mit
 * Folgen.
 *
 * Beide Adressen antworten mit einem Ausschnitt und nicht mit einer Seite: Die Vorschau
 * erscheint als Überlagerung, und der kurze Weg ist der Zweck der Funktion.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/schnellaktion')]
final class QuickActionController extends AbstractController
{
    use ChecksFormToken;
    use ChoosesDevices;
    use KnowsTheUser;

    /**
     * Was die Schnellaktion bewirken würde.
     */
    #[Route('/vorschau', name: 'quick_action_preview', methods: ['POST'])]
    public function preview(
        Request $request,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        HeatingProfileRepository $profiles,
        ControlPlanner $planner,
    ): Response {
        $this->assertCsrfToken($request, 'quick_action');
        $property = $context->current();

        if (null === $property) {
            throw $this->createNotFoundException();
        }

        $selected = $this->selectionOf($request, $property, $rooms, $devices, $groups);
        $chosen = $this->devicesOf($planner, $property, $rooms, $selected);
        $profile = $this->profileOf($request, $profiles, $property);
        $step = $this->stepOf($request);

        return $this->render('quick/_preview.html.twig', [
            'plan' => $this->planOf($planner, $property, $chosen, $step, $profile),
            'selection' => $selected,
            'step' => $step,
            'profile' => $profile,
            'rooms' => \count($selected['rooms']),
            'total' => \count($rooms->findActiveFor($property)),
        ]);
    }

    /**
     * Führt die bestätigte Vorschau aus und zeigt das Ergebnis an derselben Stelle.
     */
    #[Route('/senden', name: 'quick_action_execute', methods: ['POST'])]
    public function execute(
        Request $request,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        HeatingProfileRepository $profiles,
        ControlPlanner $planner,
        HeatingControlService $control,
        ControlRollback $rollback,
        TranslatorInterface $translator,
    ): Response {
        $this->assertCsrfToken($request, 'quick_action');
        $property = $context->current();

        if (null === $property) {
            throw $this->createNotFoundException();
        }

        $selected = $this->selectionOf($request, $property, $rooms, $devices, $groups);
        $chosen = $this->devicesOf($planner, $property, $rooms, $selected);
        $result = $this->send($request, $planner, $control, $profiles, $property, $chosen, $translator);

        if (!$result->accepted || null === $result->group) {
            return $this->render('quick/_refused.html.twig', [
                'reason' => $result->reason ?? 'control.refused.nothing_to_do',
            ]);
        }

        return $this->render('quick/_progress.html.twig', [
            'group' => $result->group,
            'reversible' => $rollback->isAvailable($result->group),
        ]);
    }

    /**
     * Die Geräte, auf die sich die Aktion bezieht.
     *
     * Ohne Auswahl sind alle aktiven Zimmer gemeint. Das ist die Zusage der Leiste; wer
     * hier nichts einsetzte, bekäme eine Aktion ohne Wirkung.
     *
     * @param array{rooms: list<Room>, devices: list<SmartHomeDevice>, groups: list<\App\Entity\DeviceGroup>} $selected
     *
     * @return list<SmartHomeDevice>
     */
    private function devicesOf(ControlPlanner $planner, Property $property, RoomRepository $rooms, array $selected): array
    {
        $chosen = $selected;

        if ([] === $chosen['rooms'] && [] === $chosen['devices'] && [] === $chosen['groups']) {
            $chosen['rooms'] = $rooms->findActiveFor($property);
        }

        return $planner->devicesOf($chosen['rooms'], $chosen['devices'], $chosen['groups']);
    }

    /**
     * @param list<SmartHomeDevice> $chosen
     */
    private function planOf(ControlPlanner $planner, Property $property, array $chosen, ?QuickStep $step, ?HeatingProfile $profile): ControlPlan
    {
        if (null !== $step) {
            return $planner->relative($property, $chosen, $step->delta());
        }

        return null === $profile
            ? new ControlPlan()
            : $planner->absolute($property, $chosen, $profile->getCelsius());
    }

    /**
     * @param list<SmartHomeDevice> $chosen
     */
    private function send(
        Request $request,
        ControlPlanner $planner,
        HeatingControlService $control,
        HeatingProfileRepository $profiles,
        Property $property,
        array $chosen,
        TranslatorInterface $translator,
    ): ControlResult {
        $step = $this->stepOf($request);
        $profile = $this->profileOf($request, $profiles, $property);

        if (null === $step && null === $profile) {
            return ControlResult::refused('control.refused.nothing_to_do');
        }

        $operation = null === $step ? ControlOperation::SetTarget : ControlOperation::ChangeTarget;

        // Die bestätigten Werte aus der Vorschau, nicht neu gerechnete: Was jemand gesehen
        // und bestätigt hat, wird gesendet.
        return $control->apply(
            $planner->confirm($chosen, $this->confirmedOf($request), $operation),
            $operation,
            $this->reasonFor($step, $profile, $translator),
            $this->actor(),
        );
    }

    /**
     * Der Anlass, der in der Historie steht.
     */
    private function reasonFor(?QuickStep $step, ?HeatingProfile $profile, TranslatorInterface $translator): string
    {
        return null === $step
            ? $translator->trans('control.reason.quick_profile', ['%profile%' => $profile?->getName() ?? ''])
            : $translator->trans('control.reason.quick_step', ['%step%' => $step->value]);
    }

    private function stepOf(Request $request): ?QuickStep
    {
        return QuickStep::tryFrom($request->request->getString('schritt'));
    }

    /**
     * Ein Profil eines anderen Objekts zählt nicht — sonst genügte eine geratene Kennung.
     */
    private function profileOf(Request $request, HeatingProfileRepository $profiles, Property $property): ?HeatingProfile
    {
        $id = $request->request->getInt('profil');
        $profile = 0 === $id ? null : $profiles->find($id);

        return null !== $profile && $profile->getProperty()->getId() === $property->getId() ? $profile : null;
    }
}
