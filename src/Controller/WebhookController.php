<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Property;
use App\Entity\Webhook;
use App\Entity\WebhookDelivery;
use App\Enum\WebhookEvent;
use App\Form\WebhookType;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookRepository;
use App\Service\PropertyContext;
use App\Service\WebhookDispatcher;
use App\Service\WebhookSecrets;
use App\Service\WebhookSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Ziele, an die Ereignisse gehen.
 *
 * Die Testauslösung meldet ehrlich, was nicht ging. Eine Schaltfläche, die immer „in
 * Ordnung" sagt, ist schlimmer als keine: Sie erzeugt Vertrauen in ein Ziel, das nicht trägt.
 *
 * Der Fehlerkorb steht neben dem Ziel. Was nicht ankam, bleibt sichtbar und lässt sich
 * erneut verschicken — ein Aufruf, der ins Leere lief, meldet sich nicht von selbst.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/schnittstelle/ziele')]
final class WebhookController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly WebhookRepository $webhooks,
        private readonly WebhookDeliveryRepository $deliveries,
        private readonly WebhookSecrets $secrets,
    ) {
    }

    #[Route('', name: 'webhooks', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (!$property instanceof Property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'webhook.title']);
        }

        return $this->render('webhook/index.html.twig', [
            'property' => $property,
            'webhooks' => $this->webhooks->findForProperty($property),
        ]);
    }

    #[Route('/neu', name: 'webhook_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context, ClockInterface $clock): Response
    {
        $property = $context->current();

        if (!$property instanceof Property) {
            return $this->redirectToRoute('webhooks');
        }

        return $this->edit($request, new Webhook($property, '', '', $clock->now()), true);
    }

    #[Route('/{id}/bearbeiten', name: 'webhook_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, Webhook $webhook, PropertyContext $context): Response
    {
        $this->assertProperty($webhook->getProperty(), $context);

        return $this->edit($request, $webhook, false);
    }

    #[Route('/{id}/entfernen', name: 'webhook_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, Webhook $webhook, PropertyContext $context): Response
    {
        $this->assertProperty($webhook->getProperty(), $context);
        $this->assertCsrfToken($request, 'webhook_remove');

        $this->webhooks->remove($webhook);
        $this->addFlash('success', 'webhook.removed');

        return $this->redirectToRoute('webhooks');
    }

    /**
     * Entfernt nur das Geheimnis — das Ziel bleibt.
     */
    #[Route('/{id}/geheimnis', name: 'webhook_forget', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function forget(Request $request, Webhook $webhook, PropertyContext $context): Response
    {
        $this->assertProperty($webhook->getProperty(), $context);
        $this->assertCsrfToken($request, 'webhook_forget');

        $this->secrets->forget($webhook);
        $this->addFlash('success', 'webhook.secret_forgotten');

        return $this->redirectToRoute('webhook_edit', ['id' => $webhook->getId()]);
    }

    /**
     * Schickt einen Testaufruf und meldet, was dabei herauskam.
     */
    #[Route('/{id}/probe', name: 'webhook_test', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function test(
        Request $request,
        Webhook $webhook,
        PropertyContext $context,
        WebhookDispatcher $dispatcher,
        WebhookSender $sender,
        ClockInterface $clock,
    ): Response {
        $this->assertProperty($webhook->getProperty(), $context);
        $this->assertCsrfToken($request, 'webhook_test');

        $delivery = $dispatcher->publishTo($webhook, WebhookEvent::MeasurementCreated, ['test' => true, 'count' => 0]);
        $reached = $sender->deliver($delivery, $clock->now());

        $this->addFlash($reached ? 'success' : 'error', $reached ? 'webhook.test_ok' : 'webhook.test_failed');

        return $this->redirectToRoute('webhook_deliveries', ['id' => $webhook->getId()]);
    }

    #[Route('/{id}/zustellungen', name: 'webhook_deliveries', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function history(Webhook $webhook, PropertyContext $context): Response
    {
        $this->assertProperty($webhook->getProperty(), $context);

        return $this->render('webhook/deliveries.html.twig', [
            'webhook' => $webhook,
            'deliveries' => $this->deliveries->findForWebhook($webhook),
        ]);
    }

    /**
     * Stellt eine gescheiterte Zustellung erneut in die Schlange.
     */
    #[Route('/zustellung/{id}/erneut', name: 'webhook_delivery_retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(Request $request, WebhookDelivery $delivery, PropertyContext $context, ClockInterface $clock): Response
    {
        $this->assertProperty($delivery->getWebhook()->getProperty(), $context);
        $this->assertCsrfToken($request, 'webhook_delivery_retry');

        $delivery->retry($clock->now());
        $this->deliveries->save($delivery);
        $this->addFlash('success', 'webhook.retry_queued');

        return $this->redirectToRoute('webhook_deliveries', ['id' => $delivery->getWebhook()->getId()]);
    }

    private function edit(Request $request, Webhook $webhook, bool $isNew): Response
    {
        $form = $this->createForm(WebhookType::class, $webhook);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $secret = $form->get('geheimnis')->getData();
            $this->secrets->save($webhook, \is_string($secret) ? $secret : null);
            $this->addFlash('success', $isNew ? 'webhook.created' : 'webhook.saved');

            return $this->redirectToRoute('webhooks');
        }

        return $this->render('webhook/form.html.twig', [
            'form' => $form,
            'webhook' => $isNew ? null : $webhook,
        ]);
    }
}
