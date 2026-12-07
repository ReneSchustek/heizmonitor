<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Automation;
use App\Entity\AutomationRun;
use App\Entity\Notification as Message;
use App\Entity\NotificationChannel;
use App\Entity\Property;
use App\Enum\AutomationOutcome;
use App\Enum\ControlOperation;
use App\Repository\AutomationRepository;
use App\Repository\AutomationRunRepository;
use App\Repository\NotificationRepository;
use App\ValueObject\AutomationInput;
use App\ValueObject\AutomationVerdict;
use App\ValueObject\ObservationValues;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Führt aus, was die Auswertung beschlossen hat.
 *
 * Hier greift die Anwendung ohne Bestätigung in eine bewohnte Wohnung ein. Das ist der
 * Sinn einer Automation und zugleich der Grund, warum jede Ausführung einen Protokolleintrag
 * bekommt und über dieselbe Steuerungskette läuft wie jeder Handgriff.
 *
 * Eine Ausführung ist eine Befehlsgruppe. Alle Zielwerte aller Aktionen gehen in eine;
 * fünf Gruppen für einen Vorgang ergäben eine Historie, in der niemand mehr sieht, was
 * zusammengehört. In der Historie steht sie als „durch Automation <Name>".
 *
 * Die Höchstzahl schaltet ab, statt zu drosseln. Eine schwingende Bedingung könnte sonst
 * stundenlang hin- und herschalten; abschalten ist laut, drosseln ist leise.
 *
 * Geschrieben wird nur, was etwas aussagt. Ein Eintrag je Minute und Automation ergäbe
 * ein Protokoll, in dem nichts steht.
 */
#[WithMonologChannel('control')]
final readonly class AutomationRunner
{
    public function __construct(
        private AutomationRepository $automations,
        private AutomationRunRepository $runs,
        private AutomationInputFactory $inputs,
        private AutomationEvaluator $evaluator,
        private HeatingControlService $control,
        private NotificationRepository $notifications,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Wertet alle eingeschalteten Automationen eines Objekts aus.
     *
     * @return int wie viele tatsächlich ausgeführt haben
     */
    public function run(Property $property): int
    {
        $input = $this->inputs->for($property);
        $executed = 0;

        foreach ($this->automations->findActiveFor($property) as $automation) {
            $executed += $this->runOne($automation, $input) ? 1 : 0;
        }

        return $executed;
    }

    /**
     * @return bool ob diese Automation ausgeführt hat
     */
    private function runOne(Automation $automation, AutomationInput $input): bool
    {
        $moment = $input->moment;
        $verdict = $this->evaluator->evaluate($automation, $input);

        if (!$verdict->match->matched) {
            // Kein Eintrag: Ein nicht ausgelöster Auslöser ist der Normalfall, und ein
            // Protokoll voller Normalfälle wird nicht gelesen.
            $this->release($automation);

            return false;
        }

        if ($automation->isTriggerHeld()) {
            // Der Auslöser hält an und ist schon bedient. Kein Eintrag: Das ergäbe eine Zeile je
            // Minute, und jemand hat den Wert vielleicht längst von Hand zurückgestellt.
            return false;
        }

        if ($this->overLimit($automation, $moment)) {
            $this->record($automation, $moment, $verdict, AutomationOutcome::LimitReached);
            $automation->stopAtLimit($moment);
            $this->automations->save($automation);

            $this->logger->warning('Die Automation {automation} hat ihre Höchstzahl erreicht und ist abgeschaltet.', [
                'automation' => $automation->getName(),
                'limit' => $automation->getDailyLimit(),
            ]);

            return false;
        }

        if (!$verdict->acts()) {
            $this->record($automation, $moment, $verdict, AutomationEvaluator::outcomeOf($verdict));

            return false;
        }

        return $this->act($automation, $moment, $verdict);
    }

    /**
     * Setzt um, was das Urteil vorsieht.
     */
    private function act(Automation $automation, \DateTimeImmutable $moment, AutomationVerdict $verdict): bool
    {
        $changes = $verdict->changes();
        $result = [] === $changes
            ? null
            : $this->control->apply($changes, ControlOperation::SetTarget, $this->reasonFor($automation));

        foreach ($verdict->channels() as $channel) {
            $this->notify($automation, $channel, $verdict, $moment);
        }

        $refused = null !== $result && !$result->accepted;
        $run = new AutomationRun(
            $automation,
            $moment,
            $refused ? AutomationOutcome::Refused : AutomationOutcome::Executed,
            $verdict->match->key,
            $verdict->match->values,
        );
        $run->setGroup($result?->group);
        $run->setActions(\count($verdict->plans));

        // Ein abgelehnter Lauf hat nichts verstellt und darf es im nächsten noch einmal versuchen.
        if (!$refused) {
            $automation->holdTrigger();
        }

        $this->keep($automation, $run, $moment);

        return !$refused;
    }

    /**
     * Legt die Nachricht in die Warteschlange — verschickt wird sie vom Versandlauf.
     */
    private function notify(
        Automation $automation,
        NotificationChannel $channel,
        AutomationVerdict $verdict,
        \DateTimeImmutable $moment,
    ): void {
        $notification = new Message(
            $automation->getProperty(),
            $channel,
            $this->translator->trans('automation.message.subject', ['%automation%' => $automation->getName()]),
            $this->translator->trans($verdict->match->key, ObservationValues::localized($verdict->match->values, $this->translator->getLocale())),
            hash('sha256', \sprintf('automation|%d|%s', (int) $automation->getId(), $moment->format('Y-m-d H:i'))),
            $moment,
        );
        $this->notifications->save($notification);
    }

    private function release(Automation $automation): void
    {
        // Nur bei einer Änderung schreiben: Dieser Weg läuft für jede Automation jede Minute.
        if ($automation->isTriggerHeld()) {
            $automation->releaseTrigger();
            $this->automations->save($automation);
        }
    }

    /**
     * Ob die Automation heute schon zu oft ausgeführt hat.
     */
    private function overLimit(Automation $automation, \DateTimeImmutable $moment): bool
    {
        return $this->runs->countExecutedSince($automation, $moment->setTime(0, 0)) >= $automation->getDailyLimit();
    }

    private function record(
        Automation $automation,
        \DateTimeImmutable $moment,
        AutomationVerdict $verdict,
        AutomationOutcome $outcome,
    ): AutomationRun {
        $run = new AutomationRun($automation, $moment, $outcome, $verdict->match->key, $verdict->match->values);
        $run->setBlockedBy($verdict->blockedBy);
        $this->keep($automation, $run, $moment);

        return $run;
    }

    /**
     * Schreibt den Lauf fest und hält ihn zugleich an der Automation nach.
     *
     * Der letzte Ausgang steht auch an der Automation: Wer die Liste überfliegt, will nicht
     * für jede Zeile ins Protokoll springen müssen.
     */
    private function keep(Automation $automation, AutomationRun $run, \DateTimeImmutable $moment): void
    {
        $this->runs->save($run);

        $automation->ran($moment, $run->getOutcome());
        $this->automations->save($automation);
    }

    /**
     * Der Anlass, der in der Steuerungshistorie steht.
     */
    private function reasonFor(Automation $automation): string
    {
        return $this->translator->trans('automation.reason', ['%automation%' => $automation->getName()]);
    }
}
