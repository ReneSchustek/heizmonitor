<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\EventListener\ConsoleLocaleListener;
use App\Repository\SettingRepository;
use App\Service\SettingCatalog;
use App\Service\SettingService;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Die Sprache der Konsole.
 *
 * Sie hat keinen angemeldeten Benutzer. Was sie hat, ist die Sprache der Installation —
 * dieselbe Einstellung, die ein neues Konto bekommt. Ein Betreiber, der seine Anwendung auf
 * Englisch stellt, liest auch `app:demo:remove` auf Englisch.
 */
final class ConsoleLocaleTest extends KernelTestCase
{
    /** Die Sprache der Oberfläche für neue Konten — und für die Konsole. */
    private const string LOCALE = 'general.locale';

    public function testACommandSpeaksTheLanguageOfTheInstallation(): void
    {
        self::bootKernel();

        // Ohne Demo-Bestand sagt der Befehl genau einen Satz — der taugt als Probe.
        self::assertStringContainsString('Es gibt keinen Demo-Bestand', $this->displayOfRemoval());

        $this->service(SettingService::class)->set(self::LOCALE, 'en', null);

        self::assertStringContainsString('There is no demo data', $this->displayOfRemoval());
    }

    /**
     * Der Befehl läuft auch dann, wenn die Sprache nicht zu lesen ist.
     *
     * Sie liegt in der Datenbank, und wenn die nicht antwortet, ist eine Auskunft am
     * wichtigsten. Geprüft wird über einen Einstellungsdienst, dessen Ablage wirft, wie es
     * eine stumme Datenbank auslöst.
     */
    public function testAnUnreadableSettingDoesNotStopTheCommand(): void
    {
        self::bootKernel();

        $settings = $this->service(SettingCatalog::class);
        $repository = $this->createStub(SettingRepository::class);
        $repository->method('findAllByKey')->willThrowException(new \RuntimeException('Die Datenbank antwortet nicht.'));

        $switcher = self::getContainer()->get('translation.locale_switcher');
        self::assertInstanceOf(LocaleSwitcher::class, $switcher);

        $listener = new ConsoleLocaleListener(
            new SettingService($settings, $repository, $this->service(ClockInterface::class)),
            $switcher,
        );

        $listener(new ConsoleCommandEvent(
            new Command('app:probe'),
            new ArrayInput([]),
            new BufferedOutput(),
        ));

        // Kein Abbruch, keine Ausnahme — und die Sprache bleibt, wie sie war.
        self::assertSame('de', $switcher->getLocale());
    }

    /**
     * Beim Aufbau des Zwischenspeichers bleibt die Datenbank unberührt.
     *
     * Wer dort eine Einstellung liest, lädt Zuordnungsdaten, bevor Doctrine sie selbst
     * ablegt, und der Aufbau bricht ab.
     */
    #[TestWith(['cache:clear'])]
    #[TestWith(['cache:warmup'])]
    public function testBuildingTheCacheDoesNotReadTheSetting(string $command): void
    {
        self::bootKernel();

        $repository = $this->createMock(SettingRepository::class);
        $repository->expects(self::never())->method('findAllByKey');

        $switcher = self::getContainer()->get('translation.locale_switcher');
        self::assertInstanceOf(LocaleSwitcher::class, $switcher);

        $listener = new ConsoleLocaleListener(
            new SettingService($this->service(SettingCatalog::class), $repository, $this->service(ClockInterface::class)),
            $switcher,
        );

        $listener(new ConsoleCommandEvent(new Command($command), new ArrayInput([]), new BufferedOutput()));
    }

    /**
     * Über den `ApplicationTester` und nicht über den `CommandTester`: Nur der Weg über die
     * Anwendung löst die Konsolenereignisse aus, und an einem davon hängt die Sprache.
     */
    private function displayOfRemoval(): string
    {
        $application = new Application(self::$kernel ?? self::bootKernel());
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);

        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'app:demo:remove']);

        return $tester->getDisplay();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
