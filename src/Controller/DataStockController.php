<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\DataInventory;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Der Datenbestand eines Objekts.
 *
 * Die Seite ist der Ort, an dem ein stehengebliebener Verbraucher auffällt. Ohne sie
 * merkt niemand, dass seit Wochen nichts mehr verdichtet wird — bis die Rohdaten abgelaufen
 * sind und die Kennzahlen dazu fehlen.
 *
 * Sie zeigt nur an. Gelöscht wird über den Befehl, nicht über eine Schaltfläche: Ein
 * Vorgang, der Daten vernichtet, gehört nicht hinter einen Klick, den ein Fehlgriff auslöst.
 */
#[IsGranted('ROLE_ADMIN')]
final class DataStockController extends AbstractController
{
    #[Route('/bestand', name: 'data_stock', methods: ['GET'])]
    public function index(PropertyContext $context, DataInventory $inventory): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'stock.title']);
        }

        return $this->render('stock/index.html.twig', [
            'property' => $property,
            'stock' => $inventory->of($property),
        ]);
    }
}
