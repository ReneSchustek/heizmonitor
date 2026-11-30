<?php

declare(strict_types=1);

namespace App\Service\Api;

use App\Attribute\ApiEndpoint;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die Beschreibung der Schnittstelle — aus dem Bestand und nicht von Hand.
 *
 * Eine von Hand gepflegte Beschreibung ist genau so aktuell wie die Aufmerksamkeit
 * dessen, der zuletzt einen Endpunkt geändert hat. Und eine falsche Beschreibung ist
 * schlimmer als keine: Ein Aufrufer glaubt ihr und sucht den Fehler bei sich.
 *
 * Gelesen werden die Wegweiser selbst; die Kurzbeschreibung steht als Attribut an der
 * Aktion. Was keinen Wegweiser hat, steht auch nicht in der Beschreibung — und was einen
 * hat, fehlt nie.
 */
final readonly class OpenApiDescription
{
    /** Die Fassung des Formats, nicht die der Anwendung. */
    private const string OPENAPI = '3.1.0';

    /** Nur Wegweiser mit diesem Namensanfang gehören zur Schnittstelle. */
    private const string PREFIX = 'api_';

    public function __construct(
        private RouterInterface $router,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'openapi' => self::OPENAPI,
            'info' => [
                'title' => $this->translator->trans('app.name'),
                'version' => 'v1',
                'description' => $this->translator->trans('api.doc.intro'),
            ],
            'servers' => [['url' => '/api/v1']],
            'components' => [
                'securitySchemes' => [
                    'token' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
            ],
            'security' => [['token' => []]],
            'paths' => $this->paths(),
        ];
    }

    /**
     * Die Endpunkte, wie sie tatsächlich erreichbar sind.
     *
     * @return array<string, array<string, mixed>>
     */
    public function paths(): array
    {
        $paths = [];

        foreach ($this->router->getRouteCollection() as $name => $route) {
            $endpoint = $this->endpointOf($route);

            if (!str_starts_with((string) $name, self::PREFIX) || !$endpoint instanceof ApiEndpoint) {
                continue;
            }

            $path = $this->relative($route->getPath());

            foreach ($route->getMethods() as $method) {
                $paths[$path][mb_strtolower($method)] = $this->operation((string) $name, $endpoint);
            }
        }

        ksort($paths);

        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(string $name, ApiEndpoint $endpoint): array
    {
        return [
            'operationId' => $name,
            'summary' => $this->translator->trans($endpoint->summary),
            'x-scope' => $endpoint->scope,
            'parameters' => array_map($this->parameter(...), $endpoint->filters),
            'responses' => [
                '200' => ['description' => $this->translator->trans('api.doc.response_ok')],
                '401' => ['description' => $this->translator->trans('api.error.invalid_token')],
                '403' => ['description' => $this->translator->trans('api.error.forbidden')],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parameter(string $filter): array
    {
        return [
            'name' => $filter,
            'in' => 'query',
            'required' => false,
            'description' => $this->translator->trans('api.filter.'.$filter),
            'schema' => ['type' => \in_array($filter, ['property', 'room', 'device', 'limit'], true) ? 'integer' : 'string'],
        ];
    }

    /**
     * Der Pfad ohne den gemeinsamen Anfang — er steht schon beim Server.
     */
    private function relative(string $path): string
    {
        return '' === ($rest = (string) preg_replace('#^/api/v1#', '', $path)) ? '/' : $rest;
    }

    private function endpointOf(Route $route): ?ApiEndpoint
    {
        $controller = $route->getDefault('_controller');

        if (!\is_string($controller) || !str_contains($controller, '::')) {
            return null;
        }

        [$class, $method] = explode('::', $controller, 2);

        if (!class_exists($class) || !method_exists($class, $method)) {
            return null;
        }

        $attributes = (new \ReflectionMethod($class, $method))->getAttributes(ApiEndpoint::class);

        return [] === $attributes ? null : $attributes[0]->newInstance();
    }
}
