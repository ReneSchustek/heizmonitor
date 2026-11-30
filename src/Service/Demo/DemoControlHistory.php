<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\ControlCommand;
use App\Entity\ControlCommandGroup;
use App\Entity\Property;
use App\Entity\SmartHomeDevice;
use App\Enum\ControlOperation;
use App\Repository\ControlCommandGroupRepository;
use App\Repository\ControlCommandRepository;
use App\ValueObject\DemoRequest;

/**
 * Die Steuerungshistorie des Demo-Bestands.
 *
 * Eine Aktion, die durchlief, und eine, die es halb tat. Der Teilfehler ist der
 * wichtigere von beiden: „4 erfolgreich, 1 fehlgeschlagen" ist die Auskunft, um die es
 * geht, und eine Oberfläche, die sie nie zu zeigen bekommt, ist nie darauf geprüft worden.
 *
 * Ohne Konto. Die Aktionen des Demo-Bestands stammen von niemandem — ein erfundener
 * Name im Änderungsprotokoll wäre eine Behauptung über eine Person.
 *
 * Mengen, Beträge und Zeiten hier sind Beispielwerte.
 */
final readonly class DemoControlHistory
{
    /** Die Solltemperatur, auf die die erste Aktion stellt. */
    private const float COMFORT = 22.0;

    /** Und die der zweiten, halb gescheiterten. */
    private const float AWAY = 17.0;

    /** Der Grund, warum das eine Gerät nicht mitzog. */
    private const string PROBLEM = 'Das Gerät hat nicht geantwortet.';

    public function __construct(
        private ControlCommandGroupRepository $groups,
        private ControlCommandRepository $commands,
    ) {
    }

    /**
     * Legt zwei Aktionen an: eine vollständige und eine mit einem Fehlschlag.
     *
     * @param list<SmartHomeDevice> $devices die Thermostate, die gestellt wurden
     */
    public function install(Property $property, array $devices, DemoRequest $request): void
    {
        if ([] === $devices) {
            return;
        }

        $this->group(
            $property,
            $devices,
            $request->until->modify('-9 days')->setTime(18, 30),
            'Abends wärmer stellen',
            self::COMFORT,
            failing: false,
        );

        $this->group(
            $property,
            $devices,
            $request->until->modify('-3 days')->setTime(7, 15),
            'Vor der Abreise absenken',
            self::AWAY,
            failing: true,
        );
    }

    /**
     * Eine Aktion samt ihren Einzelbefehlen.
     *
     * @param list<SmartHomeDevice> $devices
     */
    private function group(Property $property, array $devices, \DateTimeImmutable $moment, string $reason, float $target, bool $failing): void
    {
        $group = new ControlCommandGroup($property, ControlOperation::SetTarget, $reason, $moment);
        $group->start();
        $this->groups->save($group);

        $successful = 0;
        $failed = 0;

        foreach ($devices as $index => $device) {
            // „celsius" ist der Name, unter dem die Anwendung den gesetzten Wert führt —
            // der Verlauf liest ihn so, und die Rücknahme stellt ihn daraus wieder her.
            // Unter einem anderen Namen stünde im Verlauf „nichts gesetzt" neben einem
            // ausgeführten Befehl, und die Rücknahme fiele auf den Vorzustand zurück.
            $command = new ControlCommand($group, $device, ControlOperation::SetTarget, ['celsius' => $target], $moment);
            $command->begin($moment, ['target' => $target - 1.5]);

            // Genau eines scheitert: Ein Teilfehler ist kein Fehlschlag der ganzen Aktion,
            // und die Anwendung soll beides auseinanderhalten.
            if ($failing && 0 === $index) {
                $command->failed(self::PROBLEM, $moment->modify('+40 seconds'));
                ++$failed;
            } else {
                $command->succeeded($moment->modify('+20 seconds'));
                ++$successful;
            }

            $group->addCommand($command);
            $this->commands->save($command);
        }

        $group->finish($successful, $failed, $moment->modify('+1 minute'));
        $this->groups->save($group);
    }
}
