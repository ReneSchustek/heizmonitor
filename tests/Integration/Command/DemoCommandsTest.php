<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Repository\PropertyRepository;
use App\Service\Demo\DemoRemoval;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Der Demo-Bestand von der Konsole.
 *
 * Die Weigerung ist die Zusage, um die es hier geht. Ein erfundener Bestand neben einem
 * echten sieht aus wie ein zweites Objekt; wer ihn trotzdem will, sagt es ausdrücklich.
 *
 * Geprüft wird mit `--days`. Ein Jahr Messdaten gehört nicht in eine Prüfstrecke; was
 * dabei entsteht, prüft `DemoInstallerTest`. Hier geht es um den Ablauf des Befehls.
 */
final class DemoCommandsTest extends KernelTestCase
{
    use CreatesStructure;

    public function testTheInstallationRefusesWhereRealDataStands(): void
    {
        self::bootKernel();
        $this->createProperty('Echtes Haus');

        $tester = $this->console('app:demo:install');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('echte Daten', $tester->getDisplay());
        self::assertCount(1, $this->service(PropertyRepository::class)->findAll());
    }

    public function testAShortStockIsCreatedAndRemovedAgain(): void
    {
        self::bootKernel();

        $created = $this->console('app:demo:install', ['--days' => 3]);

        self::assertSame(Command::SUCCESS, $created->getStatusCode());
        self::assertStringContainsString('Demo-Bestand angelegt', $created->getDisplay());
        self::assertTrue($this->service(DemoRemoval::class)->exists());

        $removed = $this->console('app:demo:remove');

        self::assertSame(Command::SUCCESS, $removed->getStatusCode());
        self::assertStringContainsString('Zeilen', $removed->getDisplay());
        self::assertSame([], $this->service(PropertyRepository::class)->findAll());
    }

    public function testASecondRunReplacesTheFirst(): void
    {
        self::bootKernel();
        $this->console('app:demo:install', ['--days' => 3]);

        $again = $this->console('app:demo:install', ['--days' => 3]);

        // Zwei Demo-Bestände nebeneinander wären zweimal dieselbe Wohnung.
        self::assertSame(Command::SUCCESS, $again->getStatusCode());
        self::assertStringContainsString('war vorhanden und wurde entfernt', $again->getDisplay());
        self::assertCount(1, $this->service(PropertyRepository::class)->findAll());
    }

    public function testWithForceItIsCreatedNextToRealData(): void
    {
        self::bootKernel();
        $this->createProperty('Echtes Haus');

        $tester = $this->console('app:demo:install', ['--days' => 3, '--force' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertCount(2, $this->service(PropertyRepository::class)->findAll());
    }

    public function testWithoutADemoThereIsNothingToRemove(): void
    {
        self::bootKernel();

        $tester = $this->console('app:demo:remove');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('keinen Demo-Bestand', $tester->getDisplay());
        self::assertFalse($this->service(DemoRemoval::class)->exists());
    }

    /**
     * @param array<string, int|bool> $input
     */
    private function console(string $name, array $input = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($name));
        $tester->execute($input);

        return $tester;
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
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
