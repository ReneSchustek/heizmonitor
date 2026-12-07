<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\SmartHomeConnection;
use App\Form\SmartHomeConnectionType;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\ConnectionSecrets;
use App\Service\ConnectionTester;
use App\Service\PropertyContext;
use App\Service\ProviderRegistry;
use App\Service\StructureDependencies;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Zugänge zu den Anlagen eines Objekts.
 *
 * Der Verbindungstest antwortet mit JSON und nicht mit einer neuen Seite: Wer eine Adresse
 * eintippt, will sie prüfen können, ohne das halb ausgefüllte Formular zu verlieren.
 */
#[Route('/verbindungen')]
#[IsGranted('ROLE_ADMIN')]
final class ConnectionController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use ReportsStructureUse;

    public function __construct(
        private readonly SmartHomeConnectionRepository $smartHomeConnections,
        private readonly ConnectionSecrets $secrets,
    ) {
    }

    #[Route('', name: 'connections', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'connection.title']);
        }

        return $this->render('connection/index.html.twig', [
            'property' => $property,
            'connections' => $this->smartHomeConnections->findFor($property),
        ]);
    }

    #[Route('/neu', name: 'connection_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context, ProviderRegistry $providers): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('properties');
        }

        $kinds = $providers->choices();
        $connection = new SmartHomeConnection($property, '', reset($kinds) ?: '', '');

        return $this->edit($request, $connection, 'connection.created');
    }

    #[Route('/{id}/bearbeiten', name: 'connection_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, SmartHomeConnection $connection, PropertyContext $context): Response
    {
        $this->assertProperty($connection->getProperty(), $context);

        return $this->edit($request, $connection, 'connection.saved');
    }

    /**
     * Der Verbindungstest. Er sagt, was nicht ging: Eine pauschale Meldung ließe den
     * Benutzer raten, ob er die Adresse oder das Kennwort korrigieren muss.
     */
    #[Route('/{id}/test', name: 'connection_test', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function test(
        Request $request,
        SmartHomeConnection $connection,
        ConnectionTester $tester,
        TranslatorInterface $translator,
        PropertyContext $context,
    ): JsonResponse {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'connection_test');

        $check = $tester->test($connection);

        return new JsonResponse([
            'successful' => $check->successful,
            'message' => $translator->trans($check->message, [
                '%version%' => $check->notes[0] ?? '',
                '%devices%' => $check->notes[1] ?? '',
            ]),
            // Beides: Der Schlüssel entscheidet über die Farbe, die Beschriftung steht da.
            'state' => $connection->getState()->value,
            'stateLabel' => $translator->trans($connection->getState()->label()),
        ]);
    }

    #[Route('/{id}/zustand', name: 'connection_state', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, SmartHomeConnection $connection, PropertyContext $context): Response
    {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'connection_state');

        $connection->setActive(!$connection->isActive());
        $this->smartHomeConnections->save($connection);
        $this->addFlash('success', $connection->isActive() ? 'connection.activated' : 'connection.deactivated');

        return $this->redirectToRoute('connections');
    }

    /**
     * Gibt eine gestörte Verbindung wieder frei. Sie gilt danach als ungeprüft und nicht
     * als in Ordnung — behauptet würde sonst etwas, das niemand nachgesehen hat.
     */
    #[Route('/{id}/freigeben', name: 'connection_reset', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function release(Request $request, SmartHomeConnection $connection, PropertyContext $context): Response
    {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'connection_reset');

        $connection->reset();
        $this->smartHomeConnections->save($connection);
        $this->addFlash('success', 'connection.released');

        return $this->redirectToRoute('connections');
    }

    #[Route('/{id}/entfernen', name: 'connection_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(
        Request $request,
        SmartHomeConnection $connection,
        PropertyContext $context,
        StructureDependencies $dependencies,
        TranslatorInterface $translator,
    ): Response {
        $this->assertProperty($connection->getProperty(), $context);

        $this->assertCsrfToken($request, 'connection_remove');

        $hanging = $dependencies->of($connection);

        if ([] !== $hanging) {
            $this->reportInUse($hanging, $translator);

            return $this->redirectToRoute('connections');
        }

        $this->smartHomeConnections->remove($connection);
        $this->addFlash('success', 'connection.removed');

        return $this->redirectToRoute('connections');
    }

    private function edit(Request $request, SmartHomeConnection $connection, string $message): Response
    {
        $form = $this->createForm(SmartHomeConnectionType::class, $connection);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPassword($form, $connection);
            $this->secrets->save($connection);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('connections');
        }

        return $this->render('connection/form.html.twig', [
            'form' => $form,
            'connection' => $connection,
        ]);
    }

    /**
     * Ein leeres Kennwortfeld heißt „unverändert" und nicht „gelöscht". Wer es löschen
     * will, entfernt die Verbindung — ein Zugang ohne Kennwort ist keiner.
     *
     * @param FormInterface<SmartHomeConnection> $form
     */
    private function applyPassword(FormInterface $form, SmartHomeConnection $connection): void
    {
        $submitted = $form->get('password')->getData();

        if (\is_string($submitted) && '' !== $submitted) {
            $connection->setPassword($submitted);
        }
    }
}
