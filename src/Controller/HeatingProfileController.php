<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\HeatingProfile;
use App\Enum\Capability;
use App\Enum\ControlOperation;
use App\Form\HeatingProfileType;
use App\Repository\DeviceGroupRepository;
use App\Repository\HeatingProfileRepository;
use App\Repository\RoomRepository;
use App\Repository\SmartHomeDeviceRepository;
use App\Service\ControlPlanner;
use App\Service\HeatingControlService;
use App\Service\ProfileSuggestions;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Heizprofile: benannte Sollwerte, wahlweise mit Zeitplan.
 *
 * Ein Profil anzuwenden ist eine gewöhnliche Steueraktion — mit Vorschau, Bestätigung
 * und Eintrag in der Historie. Ein zweiter, kürzerer Weg in die Wohnung wäre genau der, den
 * später niemand im Protokoll wiederfindet.
 *
 * Die mitgelieferten Profile sind Vorschläge. Sie entstehen erst, wenn jemand sie
 * anlegt, und sind danach gewöhnliche Profile.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/heizprofile')]
final class HeatingProfileController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;
    use ChoosesDevices;
    use KnowsTheUser;

    public function __construct(
        private readonly HeatingProfileRepository $profiles,
    ) {
    }

    #[Route('', name: 'heating_profiles', methods: ['GET'])]
    public function index(PropertyContext $context, ProfileSuggestions $suggestions): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'profile.heating.title']);
        }

        return $this->render('heating_profile/index.html.twig', [
            'property' => $property,
            'profiles' => $this->profiles->findFor($property),
            'suggestions' => $suggestions->all(),
        ]);
    }

    #[Route('/neu', name: 'heating_profile_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('heating_profiles');
        }

        return $this->save($request, new HeatingProfile($property, ''), 'profile.heating.created');
    }

    /**
     * Legt einen Vorschlag als gewöhnliches Profil an.
     */
    #[Route('/vorlage/{key}', name: 'heating_profile_from_suggestion', requirements: ['key' => '[a-z]+'], methods: ['POST'])]
    public function fromSuggestion(Request $request, string $key, PropertyContext $context, ProfileSuggestions $suggestions): Response
    {
        $this->assertCsrfToken($request, 'heating_profile_suggestion');
        $property = $context->current();
        $suggestion = $suggestions->find($key);

        if (null === $property || null === $suggestion) {
            return $this->redirectToRoute('heating_profiles');
        }

        $profile = $suggestions->toProfile($suggestion, $property);
        $this->profiles->save($profile);
        $this->addFlash('success', 'profile.heating.created');

        return $this->redirectToRoute('heating_profile_edit', ['id' => $profile->getId()]);
    }

    #[Route('/{id}/bearbeiten', name: 'heating_profile_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, HeatingProfile $profile, PropertyContext $context): Response
    {
        $this->assertProperty($profile->getProperty(), $context);

        return $this->save($request, $profile, 'profile.heating.saved');
    }

    #[Route('/{id}/entfernen', name: 'heating_profile_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        HeatingProfile $profile,
        PropertyContext $context,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($profile->getProperty(), $context);
        $this->assertCsrfToken($request, 'heating_profile_remove');

        $hanging = $dependencies->of($profile);

        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('heating_profiles');
        }

        $this->profiles->remove($profile);
        $this->addFlash('success', 'profile.heating.removed');

        return $this->redirectToRoute('heating_profiles');
    }

    /**
     * Die Vorschau: Was das Profil an den gewählten Zimmern und Gruppen bewirken würde.
     */
    #[Route('/{id}/anwenden', name: 'heating_profile_apply', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function apply(
        Request $request,
        HeatingProfile $profile,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        ControlPlanner $planner,
    ): Response {
        $this->assertProperty($profile->getProperty(), $context);
        $property = $profile->getProperty();
        $selected = $this->selectionOf($request, $profile->getProperty(), $rooms, $devices, $groups);
        $chosen = $planner->devicesOf($selected['rooms'], $selected['devices'], $selected['groups']);

        return $this->render('heating_profile/apply.html.twig', [
            'profile' => $profile,
            'property' => $property,
            'rooms' => $rooms->findActiveFor($property),
            'devices' => $devices->findCapableFor($property, Capability::TemperatureWrite),
            'groups' => $groups->findFor($property),
            'selection' => $selected,
            'plan' => $request->isMethod('POST') ? $planner->absolute($property, $chosen, $profile->getCelsius()) : null,
        ]);
    }

    /**
     * Führt die bestätigte Vorschau aus.
     */
    #[Route('/{id}/senden', name: 'heating_profile_execute', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function execute(
        Request $request,
        HeatingProfile $profile,
        PropertyContext $context,
        RoomRepository $rooms,
        SmartHomeDeviceRepository $devices,
        DeviceGroupRepository $groups,
        ControlPlanner $planner,
        HeatingControlService $control,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($profile->getProperty(), $context);
        $this->assertCsrfToken($request, 'heating_profile_execute');

        $selected = $this->selectionOf($request, $profile->getProperty(), $rooms, $devices, $groups);
        $chosen = $planner->devicesOf($selected['rooms'], $selected['devices'], $selected['groups']);

        // Die bestätigten Werte aus der Vorschau, nicht neu gerechnete: Was jemand gesehen
        // und bestätigt hat, wird gesendet.
        $result = $control->apply(
            $planner->confirm($chosen, $this->confirmedOf($request), ControlOperation::SetTarget),
            ControlOperation::SetTarget,
            $translator->trans('control.reason.profile', ['%profile%' => $profile->getName()]),
            $this->actor(),
        );

        if (!$result->accepted) {
            $this->addFlash('error', $result->reason ?? 'control.refused.nothing_to_do');

            return $this->redirectToRoute('heating_profile_apply', ['id' => $profile->getId()]);
        }

        return $this->redirectToRoute('control_result', ['id' => (int) $result->group?->getId()]);
    }

    private function save(Request $request, HeatingProfile $profile, string $message): Response
    {
        $form = $this->createForm(HeatingProfileType::class, $profile, ['property' => $profile->getProperty()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->profiles->save($profile);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('heating_profiles');
        }

        return $this->render('heating_profile/form.html.twig', [
            'form' => $form,
            'profile' => $profile,
        ]);
    }
}
