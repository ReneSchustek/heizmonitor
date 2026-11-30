<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SmartHomeConnection;
use App\Port\Dto\Credentials;
use App\Port\SmartHomeProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Findet den Anbieter, der zu einer Verbindung gehört, und gibt ihm die Zugangsdaten.
 *
 * Die Zuordnung ist eine Frage an die Anbieter, keine Liste hier. Jeder nennt selbst
 * die Art, für die er zuständig ist; eine Tabelle an dieser Stelle müsste bei jedem neuen
 * Anbieter mitgepflegt werden und wäre die erste Stelle, die man vergisst.
 */
final readonly class ProviderRegistry
{
    /**
     * @param iterable<SmartHomeProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator('app.smart_home_provider')]
        private iterable $providers,
    ) {
    }

    /**
     * Der einsatzbereite Anbieter für diese Verbindung.
     */
    public function for(SmartHomeConnection $connection): SmartHomeProviderInterface
    {
        $provider = $this->of($connection->getProviderKind());

        $provider->useCredentials(new Credentials(
            $connection->getAddress(),
            $connection->getUsername(),
            $connection->getPassword() ?? '',
        ));

        return $provider;
    }

    /**
     * Was zur Auswahl steht: Anbieterkennung => Name für die Oberfläche.
     *
     * Wer erfindet, steht nicht darin. Die Attrappe ist auch im Betrieb angemeldet —
     * der Demo-Bestand hängt an ihr —, aber eine Verbindung darauf anzulegen hieße,
     * erfundene Messwerte in einen echten Bestand zu holen.
     *
     * @return array<string, string>
     */
    public function choices(): array
    {
        $choices = [];

        foreach ($this->providers as $provider) {
            if (!$provider->isDemo()) {
                $choices[$provider->name()] = $provider->kind();
            }
        }

        return $choices;
    }

    /**
     * @throws \LogicException wenn keiner zuständig ist — eine Verbindung mit unbekannter
     *                         Anbieterkennung ist ein Programmfehler, kein Betriebszustand
     */
    private function of(string $kind): SmartHomeProviderInterface
    {
        foreach ($this->providers as $provider) {
            if ($provider->kind() === $kind) {
                return $provider;
            }
        }

        throw new \LogicException(\sprintf('Für die Verbindungsart "%s" gibt es keinen Anbieter.', $kind));
    }
}
