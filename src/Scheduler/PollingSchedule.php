<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Message\DeliverWebhooks;
use App\Message\DispatchNotifications;
use App\Message\PlanNotifications;
use App\Message\PollDueConnections;
use App\Message\RunAutomations;
use App\Message\RunOverrides;
use App\Message\RunSchedules;
use App\Message\ScanAnomalies;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Der Takt, in dem nach fälligen Verbindungen, Umschaltpunkten und Auszeiten gesehen wird.
 *
 * Eine Minute ist die feinste Auflösung, in der hier etwas fällig werden kann. Der
 * Zeitplan kennt die Intervalle der Verbindungen nicht; er stößt nur an. Wäre er langsamer
 * als das kürzeste Intervall, käme eine Verbindung mit Minutentakt nie zum Zug.
 *
 * Nicht alles gehört in den Minutentakt. Ein ausgefallenes Gerät fällt in der Voreinstellung
 * nach einer Stunde auf, nicht nach einer Minute; fünf Minuten reichen für die Prüfung auf
 * Auffälligkeiten, und der Lauf liest für jedes Objekt die Räume und Geräte.
 *
 * Planung und Versand der Benachrichtigungen stehen getrennt: Ein hängender fremder Server
 * soll die Planung nicht aufhalten, und der Versand muss auch dann laufen, wenn gerade
 * nichts Neues geplant wird — eine zurückgestellte Nachricht wird sonst nie fällig.
 */
#[AsSchedule('polling')]
final class PollingSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::every('1 minute', new PollDueConnections()))
            // Minütlich, weil ein Umschaltpunkt auf die Minute genau steht.
            ->add(RecurringMessage::every('1 minute', new RunSchedules()))
            // Ebenso Beginn und Ende einer Auszeit.
            ->add(RecurringMessage::every('1 minute', new RunOverrides()))
            // Ebenso ein Zeitauslöser.
            ->add(RecurringMessage::every('1 minute', new RunAutomations()))
            // Langsamer: Ein Störungshinweis wird nicht besser, wenn er fünf Minuten
            // früher kommt — die Last vervielfachte sich aber.
            ->add(RecurringMessage::every('5 minutes', new ScanAnomalies()))
            // Gleich danach: Was auffällt, soll ohne zweiten Takt hinausgehen.
            ->add(RecurringMessage::every('5 minutes', new PlanNotifications()))
            // Und häufiger als die Planung, weil zurückgestellte Nachrichten fällig werden,
            // ohne dass etwas Neues geplant wird.
            ->add(RecurringMessage::every('1 minute', new DispatchNotifications()))
            // Ereignisse nach außen: Ein wartender Empfänger soll nicht Minuten warten, und
            // eine zurückgestellte Wiederholung wird fällig, ohne dass etwas Neues entsteht.
            ->add(RecurringMessage::every('1 minute', new DeliverWebhooks()));
    }
}
