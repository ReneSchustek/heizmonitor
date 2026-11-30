<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Payment;
use App\Entity\Unit;
use App\Form\PaymentType;
use App\Repository\PaymentRepository;
use App\Repository\UnitRepository;
use App\Service\PaymentSchedule;
use App\Service\PropertyContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Abschläge einer Einheit.
 *
 * Eine Änderung überschreibt nichts. Sie beendet den bisherigen Satz am Tag davor und
 * legt einen neuen an. Wer den Betrag stattdessen änderte, machte die Vergangenheit falsch:
 * Die Summe des letzten Jahres wäre danach eine andere, ohne dass sich an der Vergangenheit
 * etwas geändert hätte.
 *
 * Lücken werden angezeigt, nicht überbrückt. Ein Monat ohne gültigen Satz ist ein Monat
 * ohne Abschlag.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/abschlag')]
final class PaymentController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly PaymentRepository $payments,
    ) {
    }

    #[Route('', name: 'payments', methods: ['GET'])]
    public function index(PropertyContext $context, UnitRepository $units, PaymentSchedule $schedule): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'billing.payment.title']);
        }

        $entries = [];

        foreach ($units->findFor($property) as $unit) {
            $entries[] = [
                'unit' => $unit,
                'payments' => $this->payments->findForUnit($unit),
                'current' => $schedule->current($unit),
            ];
        }

        return $this->render('billing/payments.html.twig', [
            'property' => $property,
            'entries' => $entries,
        ]);
    }

    /**
     * Trägt eine Abschlagsänderung ein — als neuen Satz.
     */
    #[Route('/neu/{unit}', name: 'payment_new', requirements: ['unit' => '\d+'], methods: ['GET', 'POST'])]
    public function create(Request $request, Unit $unit, PropertyContext $context, PaymentSchedule $schedule): Response
    {
        $this->assertProperty($unit->getProperty(), $context);

        $form = $this->createForm(PaymentType::class, null, ['unit' => $unit]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $payment = $form->getData();
            \assert($payment instanceof Payment);

            // Der bisherige Satz endet am Tag davor. Das erledigt der Dienst, damit die
            // Regel an einer Stelle steht und nicht in jedem Formular.
            $schedule->replace($payment);
            $this->addFlash('success', 'billing.payment.created');

            return $this->redirectToRoute('payments');
        }

        return $this->render('billing/payment-form.html.twig', [
            'form' => $form,
            'unit' => $unit,
            'payment' => null,
            'previous' => $schedule->current($unit),
        ]);
    }

    /**
     * Berichtigt einen eingetragenen Satz.
     *
     * Er ist die Angabe über eine Zahlung und nicht die Zahlung selbst. Ein Zahlendreher
     * darf sich berichtigen lassen; ihn nur über Entfernen und Neuanlegen zu erlauben,
     * beendete dabei den Satz davor ein zweites Mal.
     *
     * Die Reihenfolge bleibt Sache des Dienstes. Verschiebt sich der Gültigkeitstag,
     * schließt `PaymentSchedule` den vorhergehenden Satz neu ab — dieselbe Regel wie beim
     * Anlegen und an derselben Stelle.
     */
    #[Route('/{id}/bearbeiten', name: 'payment_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, Payment $payment, PropertyContext $context, PaymentSchedule $schedule): Response
    {
        $unit = $payment->getUnit();
        $this->assertProperty($unit->getProperty(), $context);

        $form = $this->createForm(PaymentType::class, $payment, ['unit' => $unit]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Das Formular hat den Satz an Ort und Stelle geändert; ein zweiter Griff auf
            // die Formulardaten holte dasselbe Objekt noch einmal.
            $schedule->replace($payment);
            $this->addFlash('success', 'billing.payment.saved');

            return $this->redirectToRoute('payments');
        }

        return $this->render('billing/payment-form.html.twig', [
            'form' => $form,
            'unit' => $unit,
            'payment' => $payment,
            'previous' => null,
        ]);
    }

    #[Route('/{id}/entfernen', name: 'payment_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, Payment $payment, PropertyContext $context): Response
    {
        $this->assertProperty($payment->getProperty(), $context);
        $this->assertCsrfToken($request, 'payment_remove');

        // Ein falsch eingetragener Satz darf verschwinden — er ist keine Zahlung, sondern
        // die Angabe darüber. Der Satz davor bleibt beendet: Ihn wieder zu öffnen hieße zu
        // raten, ob das gewollt war.
        $this->payments->remove($payment);
        $this->addFlash('success', 'billing.payment.removed');

        return $this->redirectToRoute('payments');
    }
}
