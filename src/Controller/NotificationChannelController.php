<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\NotificationChannelKind;
use App\Form\NotificationChannelType;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRuleRepository;
use App\Service\NotificationChannelSecrets;
use App\Service\NotificationSender;
use App\Service\PropertyContext;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Wege, auf denen eine Nachricht hinausgeht.
 *
 * Der Testversand meldet ehrlich, was nicht ging. Eine Schaltfläche, die immer „in
 * Ordnung" sagt, ist schlimmer als keine: Sie erzeugt Vertrauen in einen Weg, der nicht
 * trägt.
 *
 * Ein Weg, an dem noch eine Regel hängt, wird nicht entfernt. Sonst verlöre die Regel
 * stillschweigend ihren Empfänger, und niemand merkte es — bis es darauf ankäme.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/benachrichtigungen/wege')]
final class NotificationChannelController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly NotificationChannelRepository $channels,
        private readonly NotificationChannelSecrets $secrets,
    ) {
    }

    #[Route('', name: 'notification_channels', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'notification.channel.title']);
        }

        return $this->render('notification_channel/index.html.twig', [
            'property' => $property,
            'channels' => $this->channels->findForProperty($property),
        ]);
    }

    #[Route('/neu', name: 'notification_channel_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('notification_channels');
        }

        return $this->edit($request, $property, null);
    }

    #[Route('/{id}/bearbeiten', name: 'notification_channel_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, NotificationChannel $channel, PropertyContext $context): Response
    {
        $this->assertProperty($channel->getProperty(), $context);

        return $this->edit($request, $channel->getProperty(), $channel);
    }

    #[Route('/{id}/entfernen', name: 'notification_channel_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        NotificationChannel $channel,
        PropertyContext $context,
        NotificationRuleRepository $rules,
        StructureDependencies $dependencies,
    ): Response {
        $this->assertProperty($channel->getProperty(), $context);
        $this->assertCsrfToken($request, 'notification_channel_remove');

        // Ein Automationsschritt verlöre sonst stillschweigend seinen Empfänger.
        if ($this->inUse($channel, $rules) || isset($dependencies->of($channel)['automation_action'])) {
            $this->addFlash('error', 'notification.channel.removed_in_use');

            return $this->redirectToRoute('notification_channels');
        }

        $this->channels->remove($channel);
        $this->addFlash('success', 'notification.channel.removed');

        return $this->redirectToRoute('notification_channels');
    }

    /**
     * Entfernt nur den Schlüssel — der Weg bleibt.
     */
    #[Route('/{id}/geheimnis', name: 'notification_channel_forget', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function forget(Request $request, NotificationChannel $channel, PropertyContext $context): Response
    {
        $this->assertProperty($channel->getProperty(), $context);
        $this->assertCsrfToken($request, 'notification_channel_forget');

        $this->secrets->forget($channel);
        $this->addFlash('success', 'notification.channel.secret_forgotten');

        return $this->redirectToRoute('notification_channel_edit', ['id' => $channel->getId()]);
    }

    /**
     * Schickt eine Testnachricht und meldet, was dabei herauskam.
     */
    #[Route('/{id}/test', name: 'notification_channel_test', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function test(
        Request $request,
        NotificationChannel $channel,
        PropertyContext $context,
        NotificationSender $sender,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($channel->getProperty(), $context);
        $this->assertCsrfToken($request, 'notification_channel_test');

        $check = $sender->send(
            $channel,
            $translator->trans('notification.test_subject'),
            $translator->trans('notification.test_body'),
        );
        $this->channels->save($channel);
        $this->addFlash($check->successful ? 'success' : 'error', $check->message);

        return $this->redirectToRoute('notification_channels');
    }

    /**
     * Anlegen und Ändern gehen denselben Weg.
     */
    private function edit(Request $request, Property $property, ?NotificationChannel $channel): Response
    {
        $form = $this->createForm(NotificationChannelType::class, $channel, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $saved = $form->getData();
            \assert($saved instanceof NotificationChannel);

            // Verschlüsselt wird an einer Stelle. Ein leeres Feld lässt den hinterlegten
            // Schlüssel stehen, statt ihn stillschweigend zu löschen.
            $this->secrets->save($saved);
            $this->addFlash('success', 'notification.channel.saved');

            return $this->redirectToRoute('notification_channels');
        }

        return $this->render('notification_channel/form.html.twig', [
            'form' => $form,
            'channel' => $channel,
            // Die Erklärung der vier Wege steht neben dem Formular: Wer einen einrichtet,
            // soll nicht erst in der Anleitung nachsehen, was ein Thema ist.
            'kinds' => NotificationChannelKind::cases(),
        ]);
    }

    private function inUse(NotificationChannel $channel, NotificationRuleRepository $rules): bool
    {
        foreach ($rules->findForProperty($channel->getProperty()) as $rule) {
            if ($this->uses($rule, $channel)) {
                return true;
            }
        }

        return false;
    }

    private function uses(NotificationRule $rule, NotificationChannel $channel): bool
    {
        foreach ($rule->getChannels() as $attached) {
            if ($attached->getId() === $channel->getId()) {
                return true;
            }
        }

        return false;
    }
}
