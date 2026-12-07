<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AnomalyRule;
use App\Entity\Property;
use App\Enum\AnomalyKind;
use App\Form\AnomalyRuleType;
use App\Repository\AnomalyRuleRepository;
use App\Service\PropertyContext;
use App\Service\SettingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Das Regelwerk: welche Art wo gilt, ab wann und wie schwer.
 *
 * Ohne Zeile gilt die Einstellung. Die Übersicht zeigt deshalb alle Arten mit ihrer Vorgabe
 * und daneben, wo eine Ausnahme davon abweicht. Eine Liste, die nur die Ausnahmen zeigt,
 * verschweigt, was tatsächlich gilt.
 *
 * Jede Regel ist einzeln abschaltbar. Wer eine nicht braucht, schaltet sie ab, statt ihre
 * Hinweise zu überlesen: Überlesene Hinweise sind der Anfang davon, alle zu überlesen.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/hinweise/regeln')]
final class AnomalyRuleController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly AnomalyRuleRepository $rules,
    ) {
    }

    #[Route('', name: 'anomaly_rules', methods: ['GET'])]
    public function index(PropertyContext $context, SettingService $settings): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'anomaly.rule.title']);
        }

        $rules = $this->rules->findForProperty($property);
        $kinds = [];

        foreach (AnomalyKind::cases() as $kind) {
            $kinds[] = [
                'kind' => $kind,
                'threshold' => null === $kind->thresholdSetting() ? null : $settings->getDecimal($kind->thresholdSetting()),
                'exceptions' => array_values(array_filter(
                    $rules,
                    static fn (AnomalyRule $rule): bool => $rule->getKind() === $kind,
                )),
            ];
        }

        return $this->render('anomaly_rule/index.html.twig', [
            'property' => $property,
            'kinds' => $kinds,
        ]);
    }

    #[Route('/neu', name: 'anomaly_rule_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('anomaly_rules');
        }

        return $this->edit($request, $property, null);
    }

    #[Route('/{id}/bearbeiten', name: 'anomaly_rule_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, AnomalyRule $rule, PropertyContext $context): Response
    {
        $this->assertProperty($rule->getProperty(), $context);

        return $this->edit($request, $rule->getProperty(), $rule);
    }

    #[Route('/{id}/entfernen', name: 'anomaly_rule_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, AnomalyRule $rule, PropertyContext $context): Response
    {
        $this->assertProperty($rule->getProperty(), $context);
        $this->assertCsrfToken($request, 'anomaly_rule_remove');

        // Die Ausnahme fällt weg, die Art bleibt: Danach gilt wieder die Einstellung.
        $this->rules->remove($rule);
        $this->addFlash('success', 'anomaly.rule.removed');

        return $this->redirectToRoute('anomaly_rules');
    }

    /**
     * Anlegen und Ändern gehen denselben Weg — nur die vorbelegte Regel fehlt beim Anlegen.
     */
    private function edit(Request $request, Property $property, ?AnomalyRule $rule): Response
    {
        $form = $this->createForm(AnomalyRuleType::class, $rule, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof AnomalyRule);

            $this->rules->save($saved);
            $this->addFlash('success', 'anomaly.rule.saved');

            return $this->redirectToRoute('anomaly_rules');
        }

        return $this->render('anomaly_rule/form.html.twig', [
            'form' => $form,
            'rule' => $rule,
        ]);
    }
}
