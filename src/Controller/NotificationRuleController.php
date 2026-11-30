<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Form\NotificationRuleType;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRuleRepository;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Regeln, die bestimmen, was worüber an wen geht.
 *
 * Ohne Regel bleibt die Anwendung still. Das ist Absicht: Eine Anwendung, die nach der
 * Installation ungefragt Nachrichten verschickt, wird abgeschaltet, bevor jemand die erste
 * gelesen hat.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/benachrichtigungen/regeln')]
final class NotificationRuleController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly NotificationRuleRepository $rules,
    ) {
    }

    #[Route('', name: 'notification_rules', methods: ['GET'])]
    public function index(PropertyContext $context, NotificationChannelRepository $channels): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'notification.rule.title']);
        }

        return $this->render('notification_rule/index.html.twig', [
            'property' => $property,
            'rules' => $this->rules->findForProperty($property),
            'channels' => $channels->findForProperty($property),
        ]);
    }

    #[Route('/neu', name: 'notification_rule_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('notification_rules');
        }

        return $this->edit($request, $property, null);
    }

    #[Route('/{id}/bearbeiten', name: 'notification_rule_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, NotificationRule $rule, PropertyContext $context): Response
    {
        $this->assertProperty($rule->getProperty(), $context);

        return $this->edit($request, $rule->getProperty(), $rule);
    }

    #[Route('/{id}/entfernen', name: 'notification_rule_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, NotificationRule $rule, PropertyContext $context): Response
    {
        $this->assertProperty($rule->getProperty(), $context);
        $this->assertCsrfToken($request, 'notification_rule_remove');

        // Die Wege bleiben: An ihnen hängen andere Regeln, und ihre Zugangsdaten wären sonst
        // neu einzutragen.
        $this->rules->remove($rule);
        $this->addFlash('success', 'notification.rule.removed');

        return $this->redirectToRoute('notification_rules');
    }

    private function edit(Request $request, Property $property, ?NotificationRule $rule): Response
    {
        $form = $this->createForm(NotificationRuleType::class, $rule, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof NotificationRule);

            $this->rules->save($saved);
            $this->addFlash('success', 'notification.rule.saved');

            return $this->redirectToRoute('notification_rules');
        }

        return $this->render('notification_rule/form.html.twig', [
            'form' => $form,
            'rule' => $rule,
        ]);
    }
}
