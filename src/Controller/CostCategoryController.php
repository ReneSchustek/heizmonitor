<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CostCategory;
use App\Form\CostCategoryType;
use App\Repository\CostCategoryRepository;
use App\Repository\CostRepository;
use App\Service\CostCategorySuggestions;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Kostenarten eines Objekts.
 *
 * Nichts davon steht im Programm. Nahwärme, Wasser und Wartung sind Vorschläge, die
 * jemand anlegt; jede Abrechnung führt andere Positionen, und eine fest verdrahtete Liste
 * wäre am Tag der ersten fremden Rechnung falsch.
 *
 * Eine Kostenart, an der Posten hängen, wird abgeschaltet statt gelöscht. Sonst
 * verschwände die Zuordnung einer Abrechnung, die es weiterhin gibt.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abrechnung/kostenarten')]
final class CostCategoryController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly CostCategoryRepository $categories,
    ) {
    }

    #[Route('', name: 'cost_categories', methods: ['GET'])]
    public function index(PropertyContext $context, CostCategorySuggestions $suggestions): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'billing.category.title']);
        }

        return $this->render('billing/categories.html.twig', [
            'property' => $property,
            'categories' => $this->categories->findFor($property),
            'suggestions' => $suggestions->all(),
        ]);
    }

    #[Route('/neu', name: 'cost_category_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('cost_categories');
        }

        return $this->save($request, new CostCategory($property, ''), 'billing.category.created');
    }

    /**
     * Legt einen Vorschlag als gewöhnliche Kostenart an.
     */
    #[Route('/vorlage/{key}', name: 'cost_category_from_suggestion', requirements: ['key' => '[a-z_]+'], methods: ['POST'])]
    public function fromSuggestion(Request $request, string $key, PropertyContext $context, CostCategorySuggestions $suggestions): Response
    {
        $this->assertCsrfToken($request, 'cost_category_suggestion');
        $property = $context->current();
        $suggestion = $suggestions->find($key);

        if (null === $property || null === $suggestion) {
            return $this->redirectToRoute('cost_categories');
        }

        $category = $suggestions->toCostCategory($suggestion, $property);
        $existing = $this->categories->findOneBy(['property' => $property, 'name' => $category->getName()]);

        // Ein zweiter Klick auf denselben Vorschlag führt zur vorhandenen Kostenart.
        if (null !== $existing) {
            return $this->redirectToRoute('cost_category_edit', ['id' => $existing->getId()]);
        }

        $this->categories->save($category);
        $this->addFlash('success', 'billing.category.created');

        return $this->redirectToRoute('cost_category_edit', ['id' => $category->getId()]);
    }

    #[Route('/{id}/bearbeiten', name: 'cost_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, CostCategory $category, PropertyContext $context): Response
    {
        $this->assertProperty($category->getProperty(), $context);

        return $this->save($request, $category, 'billing.category.saved');
    }

    #[Route('/{id}/entfernen', name: 'cost_category_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, CostCategory $category, PropertyContext $context, CostRepository $costs): Response
    {
        $this->assertProperty($category->getProperty(), $context);
        $this->assertCsrfToken($request, 'cost_category_remove');

        if ($costs->countForCategory($category) > 0) {
            // An der Kostenart hängen Posten. Sie zu löschen nähme die Zuordnung einer
            // Abrechnung mit, die es weiterhin gibt — abgeschaltet wird sie stattdessen.
            $this->addFlash('error', 'billing.category.in_use');

            return $this->redirectToRoute('cost_categories');
        }

        $this->categories->remove($category);
        $this->addFlash('success', 'billing.category.removed');

        return $this->redirectToRoute('cost_categories');
    }

    private function save(Request $request, CostCategory $category, string $message): Response
    {
        $form = $this->createForm(CostCategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->categories->save($category);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('cost_categories');
        }

        return $this->render('billing/category-form.html.twig', [
            'form' => $form,
            'category' => $category,
        ]);
    }
}
