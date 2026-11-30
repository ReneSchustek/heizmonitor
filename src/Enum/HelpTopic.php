<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Die Themen der Hilfe.
 *
 * Die Seite zählt nicht auf, was sie kennt, sondern was sich meldet. Ein neues Thema
 * entsteht hier und erscheint damit auf der Seite, im Inhaltsverzeichnis und als Ziel einer
 * Kontexthilfe — ohne eine Änderung an einer Vorlage.
 *
 * Der Wert trägt den Anker. Er steht in der Adresszeile, sobald jemand einen Verweis auf
 * ein Thema weitergibt; deshalb ist er lesbar und nicht durchnummeriert.
 */
enum HelpTopic: string
{
    case Overview = 'overview';
    case Structure = 'structure';
    case Connections = 'connections';
    case Measurements = 'measurements';
    case Analysis = 'analysis';
    case Control = 'control';
    case Billing = 'billing';
    case Forecast = 'forecast';
    case Weather = 'weather';
    case Anomalies = 'anomalies';
    case Operations = 'operations';
    case Account = 'account';

    public function title(): string
    {
        return 'help.topic.'.$this->value.'.title';
    }

    public function text(): string
    {
        return 'help.topic.'.$this->value.'.text';
    }

    /**
     * Der Anker in der Adresse. Ein Verweis auf ein einzelnes Thema soll sich weitergeben
     * lassen — und im Verlauf des Browsers erkennbar bleiben.
     */
    public function anchor(): string
    {
        return 'hilfe-'.$this->value;
    }
}
