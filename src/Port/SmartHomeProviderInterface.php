<?php

declare(strict_types=1);

namespace App\Port;

use App\Port\Dto\ConnectionCheck;
use App\Port\Dto\ControlAction;
use App\Port\Dto\ControlOutcome;
use App\Port\Dto\Credentials;
use App\Port\Dto\DeviceCandidate;
use App\Port\Dto\DeviceReading;
use App\Port\Exception\IntegrationException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Der Zugang zu einem Smart-Home-System.
 *
 * Die Schnittstelle kennt keinen Hersteller. Sie ist gegen die fachliche Frage
 * entworfen — „welche Geräte gibt es, was melden sie, was sollen sie tun" — und nicht
 * gegen die Schnittstelle eines bestimmten Anbieters. Wer den Anbieter zuerst baut und das
 * Interface daraus ableitet, bekommt eines, das beim zweiten Anbieter nicht passt.
 *
 * Umsetzungen liegen ausschließlich unter `src/Integration/`. Ein Herstellerbegriff
 * außerhalb davon ist ein Befund — geprüft wird das in der Testreihe.
 */
#[AutoconfigureTag('app.smart_home_provider')]
interface SmartHomeProviderInterface extends Provider
{
    /**
     * Die Art von Verbindung, für die dieser Anbieter zuständig ist.
     *
     * Er nennt sie, statt auf Nachfrage ja oder nein zu sagen: So lässt sich auch
     * aufzählen, was überhaupt zur Auswahl steht, ohne eine zweite Liste zu pflegen.
     */
    public function kind(): string;

    /**
     * Ob dieser Anbieter erfundene Werte liefert.
     *
     * Er sagt es selbst, statt dass eine Liste es für ihn sagt. Was erfindet, steht
     * nicht zur Auswahl, wenn jemand eine Verbindung anlegt: Ein Bestand aus erfundenen
     * Messwerten, den niemand als solchen erkennt, ist genau das, was diese Anwendung
     * nirgends zulässt. Für den Demo-Bestand wird die Verbindung eigens angelegt, und der
     * ist durchgehend gekennzeichnet.
     */
    public function isDemo(): bool;

    /**
     * Setzt die Zugangsdaten für die folgenden Aufrufe.
     *
     * Sie stehen nicht im Konstruktor, weil derselbe Anbieter nacheinander mit mehreren
     * Anlagen spricht — mehrere Verbindungen je Objekt sind der Normalfall. Wer sie
     * vergisst, bekommt keinen stillen Fehlversuch, sondern eine Ausnahme.
     */
    public function useCredentials(Credentials $credentials): void;

    /**
     * Prüft die Verbindung, ohne etwas zu verändern.
     *
     * Wirft nicht, sondern berichtet: Ein Verbindungstest, der eine Ausnahme wirft, ist
     * für die Oberfläche unbrauchbar — dort soll stehen, was nicht ging.
     */
    public function testConnection(): ConnectionCheck;

    /**
     * Welche Geräte es gibt. Übernommen wird nichts — das entscheidet der Benutzer.
     *
     * @return list<DeviceCandidate>
     *
     * @throws IntegrationException
     */
    public function discover(): array;

    /**
     * Der augenblickliche Stand aller Geräte.
     *
     * Alles auf einmal und nicht Gerät für Gerät: Die meisten Systeme liefern den ganzen
     * Stand in einer Antwort, und zwölf Einzelabfragen wären zwölf Gelegenheiten für einen
     * Teilausfall.
     *
     * @return list<DeviceReading>
     *
     * @throws IntegrationException
     */
    public function readAll(): array;

    /**
     * Führt einen Steuerbefehl aus.
     *
     * Das Ergebnis sagt, ob es geklappt hat — auch ein Teilerfolg wird als solcher
     * gemeldet und nicht als pauschaler Erfolg.
     *
     * @throws IntegrationException
     */
    public function execute(ControlAction $action): ControlOutcome;
}
