<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Property;
use App\Form\PropertyType;
use App\Repository\PropertyRepository;
use App\Service\PropertyContext;
use App\Service\SettingService;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Objekte — Haus, Wohnung, Ferienwohnung.
 *
 * Das Wählen darf jeder, der die Anwendung sieht: Ein Betrachter liest Auswertungen, und
 * die beziehen sich auf ein Objekt. Anlegen und Ändern bleibt beim Verwalter.
 */
#[Route('/objekte')]
final class PropertyController extends AbstractController
{
    use ChecksFormToken;
    use ReportsStructureUse;

    public function __construct(
        private readonly PropertyRepository $properties,
    ) {
    }

    #[Route('', name: 'properties', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(StructureDependencies $dependencies, TranslatorInterface $translator): Response
    {
        $entries = [];

        foreach ($this->properties->findAllOrdered() as $property) {
            $entries[] = [
                'property' => $property,
                'inUse' => $this->describeDependencies($dependencies->of($property), $translator),
            ];
        }

        return $this->render('property/index.html.twig', ['entries' => $entries]);
    }

    #[Route('/neu', name: 'property_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function create(Request $request, SettingService $settings, ClockInterface $clock): Response
    {
        // Zeitzone und Währung des ersten Objekts kommen aus den Einstellungen. Wer nur
        // ein Objekt führt, soll sie nicht zweimal eintragen müssen.
        $property = new Property(
            '',
            $settings->getText('general.timezone'),
            $settings->getText('billing.currency'),
            $clock->now(),
        );

        return $this->edit($request, $property, 'property.created');
    }

    #[Route('/{id}/bearbeiten', name: 'property_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function change(Request $request, Property $property): Response
    {
        return $this->edit($request, $property, 'property.saved');
    }

    #[Route('/{id}/entfernen', name: 'property_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function remove(
        Request $request,
        Property $property,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $this->assertCsrfToken($request, 'property_remove');
        $hanging = $dependencies->of($property);

        // Was Daten trägt, verschwindet nicht. Die Datenbank wiese das Löschen ohnehin ab;
        // hier steht die freundliche Fassung derselben Regel — mit der Auskunft, was hängt.
        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('properties');
        }

        $this->properties->remove($property);
        $this->addFlash('success', 'property.removed');

        return $this->redirectToRoute('properties');
    }

    /**
     * Deaktivieren statt Löschen — der Weg für alles, woran Daten hängen.
     */
    #[Route('/{id}/zustand', name: 'property_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggle(Request $request, Property $property): Response
    {
        $this->assertCsrfToken($request, 'property_state');

        $property->setActive(!$property->isActive());
        $this->properties->save($property);
        $this->addFlash('success', $property->isActive() ? 'structure.activated' : 'structure.deactivated');

        return $this->redirectToRoute('properties');
    }

    /**
     * Die Kennung steht im Rumpf und nicht im Weg: Der Umschalter in der Seitenleiste ist
     * ein Auswahlfeld mit einer Schaltfläche und kommt damit ohne JavaScript aus.
     */
    #[Route('/wahl', name: 'property_select', methods: ['POST'])]
    public function select(Request $request, PropertyContext $context): Response
    {
        $this->assertCsrfToken($request, 'property_select');

        $property = $this->properties->find($request->request->getInt('property'));

        if (!$property instanceof Property || !$property->isActive()) {
            throw $this->createNotFoundException();
        }

        $context->select($property);

        return $this->redirectToRoute('dashboard');
    }

    private function edit(Request $request, Property $property, string $message): Response
    {
        $form = $this->createForm(PropertyType::class, $property);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->properties->save($property);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('properties');
        }

        return $this->render('property/edit.html.twig', [
            'form' => $form,
            'property' => $property,
        ]);
    }
}
