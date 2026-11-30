<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Automation;
use App\Entity\Property;
use App\Form\AutomationType;
use App\Repository\AutomationRepository;
use App\Repository\AutomationRunRepository;
use App\Service\AutomationCheck;
use App\Service\AutomationDryRun;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Automationen: wenn das passiert, tue jenes.
 *
 * Hier greift die Anwendung ohne Rückfrage in eine bewohnte Wohnung ein. Deshalb steht
 * neben jeder Automation der Probelauf, und neben jeder Ausführung ihr Protokoll.
 *
 * Eine Automation, die nie auslösen kann, entsteht gar nicht erst. Ein Fensterauslöser
 * ohne Fensterkontakt bliebe stumm, und der Betreiber suchte den Fehler an der falschen
 * Stelle.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/automationen')]
final class AutomationController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    /** So weit reicht der Blick zurück im Probelauf, in Tagen: Eine Woche zeigt jeden Wochentag einmal. */
    private const int LOOK_BACK = 7;

    public function __construct(
        private readonly AutomationRepository $automations,
        private readonly AutomationCheck $check,
    ) {
    }

    #[Route('', name: 'automations', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'automation.title']);
        }

        return $this->render('automation/index.html.twig', [
            'property' => $property,
            'automations' => $this->automations->findForProperty($property),
        ]);
    }

    #[Route('/neu', name: 'automation_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context, TranslatorInterface $translator): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('automations');
        }

        return $this->edit($request, $property, null, $translator);
    }

    #[Route('/{id}/bearbeiten', name: 'automation_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(
        Request $request,
        Automation $automation,
        PropertyContext $context,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($automation->getProperty(), $context);

        return $this->edit($request, $automation->getProperty(), $automation, $translator);
    }

    /**
     * Der Probelauf: was jetzt geschähe und wie oft es zuletzt geschehen wäre.
     *
     * Er führt nichts aus. Eine Automation, die man nur im Ernstfall
     * erprobt, wird beim ersten Auslösen zum Experiment — mit der Heizung einer bewohnten
     * Wohnung.
     */
    #[Route('/{id}/probelauf', name: 'automation_dry_run', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function dryRun(Automation $automation, PropertyContext $context, AutomationDryRun $dryRun): Response
    {
        $this->assertProperty($automation->getProperty(), $context);

        return $this->render('automation/dry-run.html.twig', [
            'automation' => $automation,
            'verdict' => $dryRun->now($automation),
            'report' => $dryRun->looking($automation, self::LOOK_BACK),
        ]);
    }

    #[Route('/{id}/protokoll', name: 'automation_runs', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function runs(Automation $automation, PropertyContext $context, AutomationRunRepository $runs): Response
    {
        $this->assertProperty($automation->getProperty(), $context);

        return $this->render('automation/runs.html.twig', [
            'automation' => $automation,
            'runs' => $runs->findForAutomation($automation),
        ]);
    }

    #[Route('/{id}/entfernen', name: 'automation_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, Automation $automation, PropertyContext $context): Response
    {
        $this->assertProperty($automation->getProperty(), $context);
        $this->assertCsrfToken($request, 'automation_remove');

        $this->automations->remove($automation);
        $this->addFlash('success', 'automation.removed');

        return $this->redirectToRoute('automations');
    }

    /**
     * Schaltet eine Automation ein oder aus.
     *
     * Der schnellste Weg ist der wichtigste. Wer merkt, dass eine Automation Unsinn
     * macht, will sie mit einem Griff stillstellen und nicht erst ein Formular ausfüllen.
     */
    #[Route('/{id}/schalter', name: 'automation_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, Automation $automation, PropertyContext $context): Response
    {
        $this->assertProperty($automation->getProperty(), $context);
        $this->assertCsrfToken($request, 'automation_toggle');

        $automation->setActive(!$automation->isActive());
        $this->automations->save($automation);
        $this->addFlash('success', $automation->isActive() ? 'automation.activated' : 'automation.deactivated');

        return $this->redirectToRoute('automations');
    }

    private function edit(
        Request $request,
        Property $property,
        ?Automation $automation,
        TranslatorInterface $translator,
    ): Response {
        $form = $this->createForm(AutomationType::class, $automation, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->acceptable($form, $translator)) {
            $saved = $form->getData();
            \assert($saved instanceof Automation);

            $this->automations->save($saved);
            $this->addFlash('success', 'automation.saved');

            return $this->redirectToRoute('automations');
        }

        return $this->render('automation/form.html.twig', [
            'form' => $form,
            'automation' => $automation,
        ]);
    }

    /**
     * Ob die Automation überhaupt etwas werden kann.
     *
     * @param FormInterface<mixed> $form
     */
    private function acceptable(FormInterface $form, TranslatorInterface $translator): bool
    {
        $automation = $form->getData();
        \assert($automation instanceof Automation);

        $refusal = $this->check->refusalFor($automation);

        if (null === $refusal) {
            return true;
        }

        // Der Grund steht im gewöhnlichen Katalog. Übersetzt wird er hier, weil die
        // Formularanzeige eine Fehlermeldung nur noch durch "validators" schickt.
        $form->addError(new FormError($translator->trans($refusal)));

        return false;
    }
}
