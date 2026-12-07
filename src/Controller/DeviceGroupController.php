<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DeviceGroup;
use App\Form\DeviceGroupType;
use App\Repository\DeviceGroupRepository;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die eigenen Gerätegruppen.
 *
 * Sie gehören der Anwendung. Mit den Gruppen der Anlage haben sie nichts zu tun: Es gibt
 * keine Übernahme und keinen Abgleich. Zwei Wahrheiten über dieselbe Frage laufen
 * auseinander, und niemand wüsste danach, welche gilt.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/gruppen')]
final class DeviceGroupController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;

    public function __construct(
        private readonly DeviceGroupRepository $groups,
    ) {
    }

    #[Route('', name: 'device_groups', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'device_group.title']);
        }

        return $this->render('device_group/index.html.twig', [
            'property' => $property,
            'groups' => $this->groups->findFor($property),
        ]);
    }

    #[Route('/neu', name: 'device_group_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('device_groups');
        }

        return $this->edit($request, new DeviceGroup($property, ''), 'device_group.created');
    }

    #[Route('/{id}/bearbeiten', name: 'device_group_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, DeviceGroup $group, PropertyContext $context): Response
    {
        $this->assertProperty($group->getProperty(), $context);

        return $this->edit($request, $group, 'device_group.saved');
    }

    #[Route('/{id}/entfernen', name: 'device_group_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        DeviceGroup $group,
        PropertyContext $context,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($group->getProperty(), $context);

        $this->assertCsrfToken($request, 'device_group_remove');

        $hanging = $dependencies->of($group);

        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('device_groups');
        }

        $this->groups->remove($group);
        $this->addFlash('success', 'device_group.removed');

        return $this->redirectToRoute('device_groups');
    }

    private function edit(Request $request, DeviceGroup $group, string $message): Response
    {
        $form = $this->createForm(DeviceGroupType::class, $group, ['property' => $group->getProperty()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->groups->save($group);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('device_groups');
        }

        return $this->render('device_group/form.html.twig', [
            'form' => $form,
            'group' => $group,
        ]);
    }
}
