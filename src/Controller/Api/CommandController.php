<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Attribute\ApiEndpoint;
use App\Entity\Property;
use App\Repository\PropertyRepository;
use App\Service\Api\ApiCommands;
use App\Service\Api\ApiFeed;
use App\Service\Api\ApiProblem;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Steueraktionen über die Schnittstelle — lesen darf jedes Token, stellen nur eines.
 *
 * Die gefährlichste Stelle der ganzen Schnittstelle. Ein Token, das Heizungen verstellt,
 * braucht einen eigenen Rechteumfang; deshalb steht die Prüfung an der Aktion und nicht am
 * Controller. Ein Lesetoken bekommt hier eine Absage und keine halbe Ausführung.
 *
 * Es braucht zwei Aufrufe. Der erste liefert die Vorschau samt Abdruck, der zweite legt
 * den Abdruck vor und führt aus. Steuerbefehle werden also auch über die Schnittstelle nie
 * ungesehen ausgeführt.
 */
#[Route('/api/v1')]
final class CommandController extends AbstractController
{
    use ServesPages;

    #[IsGranted('ROLE_API_READ')]
    #[ApiEndpoint(summary: 'api.doc.commands', filters: ['property', 'from', 'until', 'limit', 'cursor'])]
    #[Route('/commands', name: 'api_commands', methods: ['GET'])]
    public function commands(Request $request, ApiFeed $feed): JsonResponse
    {
        return $this->page($feed->commandGroups($this->filterOf($request)));
    }

    #[IsGranted('ROLE_API_CONTROL')]
    #[ApiEndpoint(summary: 'api.doc.commands_create', scope: 'control')]
    #[Route('/commands', name: 'api_commands_create', methods: ['POST'])]
    public function create(
        Request $request,
        ApiCommands $commands,
        ApiProblem $problem,
        PropertyRepository $properties,
    ): JsonResponse {
        $body = $this->bodyOf($request);

        if (null === $body) {
            return $problem->response(Response::HTTP_BAD_REQUEST, 'malformed_body');
        }

        $property = is_numeric($body['property'] ?? null) ? $properties->find((int) $body['property']) : null;

        if (!$property instanceof Property) {
            return $problem->response(Response::HTTP_BAD_REQUEST, 'unknown_property');
        }

        if (!is_numeric($body['target'] ?? null)) {
            return $problem->response(Response::HTTP_BAD_REQUEST, 'missing_target');
        }

        $rooms = $this->identifiersOf($body['rooms'] ?? null);
        $devices = $this->identifiersOf($body['devices'] ?? null);
        $celsius = (float) $body['target'];
        $confirmation = \is_string($body['confirmation'] ?? null) ? $body['confirmation'] : null;

        if (null === $confirmation) {
            return new JsonResponse($commands->preview($property, $rooms, $devices, $celsius));
        }

        $outcome = $commands->execute($property, $rooms, $devices, $celsius, $confirmation);

        if ('accepted' !== $outcome['status']) {
            return $problem->response(Response::HTTP_CONFLICT, $outcome['code'] ?? 'nothing_to_do');
        }

        return new JsonResponse($outcome, Response::HTTP_ACCEPTED);
    }

    /**
     * Der Anfragekörper als Feld — oder nichts, wenn er keiner ist.
     *
     * @return array<string, mixed>|null
     */
    private function bodyOf(Request $request): ?array
    {
        try {
            // Die Tiefe 8 ist ein Richtwert, nicht gemessen.
            $body = json_decode($request->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($body) ? $body : null;
    }

    /**
     * @return list<int>
     */
    private function identifiersOf(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $identifiers = [];

        foreach ($value as $entry) {
            if (is_numeric($entry) && (int) $entry > 0) {
                $identifiers[] = (int) $entry;
            }
        }

        return $identifiers;
    }
}
