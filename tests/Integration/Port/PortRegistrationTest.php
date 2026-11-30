<?php

declare(strict_types=1);

namespace App\Tests\Integration\Port;

use App\Integration\Fake\FakeBillingDocumentParser;
use App\Integration\Fake\FakeNotificationProvider;
use App\Integration\Fake\FakeSmartHomeProvider;
use App\Integration\Fake\FakeWeatherProvider;
use App\Integration\Fritz\FritzSmartHomeProvider;
use App\Port\BillingDocumentParserInterface;
use App\Port\NotificationProviderInterface;
use App\Port\Provider;
use App\Port\SmartHomeProviderInterface;
use App\Port\WeatherProviderInterface;
use App\Service\ProviderRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Container;

/**
 * Die Anmeldung der Ports.
 *
 * Zwei Aussagen: Jeder Port hat mindestens eine Umsetzung — eine Schnittstelle, die
 * niemand umsetzt, ist eine Abstraktion ohne Gegenstück und wird beim ersten echten
 * Anbieter ohnehin umgebaut. Und die Attrappen sind im Betrieb nicht angemeldet.
 *
 * Die Attrappe der Anlagen ist die Ausnahme: Sie ist auch im Betrieb angemeldet, weil der
 * Demo-Bestand an ihr hängt und die Anwendung für seine Verbindungen sonst keinen Anbieter
 * fände. Zur Auswahl steht sie trotzdem nicht, denn sie weist sich selbst als erfindend aus,
 * und die Liste übergeht sie.
 */
final class PortRegistrationTest extends KernelTestCase
{
    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryPortHasAnImplementation(string $port, string $implementation): void
    {
        self::bootKernel();

        $service = static::getContainer()->get($implementation);

        self::assertInstanceOf($port, $service);
        self::assertInstanceOf(Provider::class, $service);
    }

    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryProviderCarriesATimeLimit(string $port, string $implementation): void
    {
        self::bootKernel();

        $service = static::getContainer()->get($implementation);
        self::assertInstanceOf(Provider::class, $service);

        // Ohne Grenze bindet ein hängender Aufruf einen Arbeiter, und der nächste Lauf des
        // Zeitplans staut sich dahinter auf.
        self::assertGreaterThan(0, $service->timeout());
        self::assertNotSame('', $service->name());
    }

    public function testTheFakesAreNotRegisteredInProduction(): void
    {
        $kernel = static::createKernel(['environment' => 'prod', 'debug' => false]);
        $kernel->boot();

        $container = $kernel->getContainer();
        self::assertInstanceOf(Container::class, $container);

        // `getRemovedIds()` nennt auch, was als privater Dienst weggeräumt wurde. Ohne das
        // sähe der Test nur die öffentlichen und wäre grün, ohne etwas zu prüfen.
        $known = [...$container->getServiceIds(), ...array_keys($container->getRemovedIds())];

        // Ein Betrieb, der versehentlich erfundene Messwerte anzeigt, ist schlimmer als
        // einer, der gar keine hat: Man sieht es ihm nicht an.
        foreach (array_column(self::ports(), 1) as $fake) {
            if (FakeSmartHomeProvider::class === $fake) {
                continue;
            }

            self::assertNotContains($fake, $known, \sprintf('"%s" ist im Betrieb angemeldet.', $fake));
        }

        self::assertContains(FakeSmartHomeProvider::class, $known);
    }

    public function testTheFakeOfTheInstallationsIsNotOnOffer(): void
    {
        self::bootKernel();
        $choices = $this->providers()->choices();

        // Angemeldet ja, wählbar nein: Eine Verbindung auf erfundene Messwerte wäre genau
        // der Bestand, den diese Anwendung nirgends zulässt.
        self::assertNotContains(FakeSmartHomeProvider::KIND, $choices);
        self::assertContains(FritzSmartHomeProvider::KIND, $choices);
    }

    public function testOnlyTheFakeSaysItInvents(): void
    {
        self::bootKernel();

        self::assertTrue($this->provider(FakeSmartHomeProvider::class)->isDemo());
        self::assertFalse($this->provider(FritzSmartHomeProvider::class)->isDemo());
    }

    /**
     * @param class-string<SmartHomeProviderInterface> $id
     */
    private function provider(string $id): SmartHomeProviderInterface
    {
        $service = static::getContainer()->get($id);
        self::assertInstanceOf(SmartHomeProviderInterface::class, $service);

        return $service;
    }

    private function providers(): ProviderRegistry
    {
        $service = static::getContainer()->get(ProviderRegistry::class);
        self::assertInstanceOf(ProviderRegistry::class, $service);

        return $service;
    }

    /**
     * @return list<array{class-string, class-string}>
     */
    public static function ports(): array
    {
        return [
            [SmartHomeProviderInterface::class, FakeSmartHomeProvider::class],
            [WeatherProviderInterface::class, FakeWeatherProvider::class],
            [BillingDocumentParserInterface::class, FakeBillingDocumentParser::class],
            [NotificationProviderInterface::class, FakeNotificationProvider::class],
        ];
    }
}
