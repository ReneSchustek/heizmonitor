<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Anomaly;
use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Entity\Room;
use App\Entity\Setting;
use App\Enum\AnomalyKind;
use App\Enum\FindingSeverity;
use App\Enum\NotificationChannelKind;
use App\Enum\SettingScope;
use App\Repository\AnomalyRepository;
use App\Repository\NotificationChannelRepository;
use App\Repository\NotificationRepository;
use App\Repository\NotificationRuleRepository;
use App\Repository\SettingRepository;
use App\Service\NotificationPlanner;
use App\Tests\Support\CreatesStructure;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Aus offenen Auffälligkeiten werden Nachrichten — oder eben keine.
 *
 * Die Gefahr ist die Menge. Sperrfrist, Sammelfenster und Ruhezeit halten dagegen; jede
 * der drei wird hier einzeln geprüft.
 *
 * Kritisches geht sofort und einzeln. Es wartet auf keine Ruhezeit und wird nicht
 * zusammengefasst.
 */
final class NotificationPlannerTest extends KernelTestCase
{
    use CreatesStructure;

    private Property $property;

    private Room $room;

    private NotificationChannel $channel;

    public function testWithoutARuleNothingIsPlanned(): void
    {
        $this->prepare();
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(0, $this->planner()->plan($this->property));
        self::assertSame(0, $this->notifications()->count([]));
    }

    public function testAnOpenFindingBecomesAMessage(): void
    {
        $this->prepare();
        $this->rule();
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(1, $this->planner()->plan($this->property));

        $found = $this->queue()[0];
        self::assertSame($this->channel->getId(), $found->getChannel()->getId());
        self::assertStringContainsString('Bad', $found->getSubject());
        self::assertStringContainsString('120', $found->getBody());
    }

    public function testALighterFindingStaysBehind(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setMinimumSeverity(FindingSeverity::Critical);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Notice);

        self::assertSame(0, $this->planner()->plan($this->property));
    }

    public function testTheCooldownPreventsARepetition(): void
    {
        $this->prepare();
        $this->rule();
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(1, $this->planner()->plan($this->property));
        self::assertSame(0, $this->planner()->plan($this->property));
        self::assertCount(1, $this->queue());
    }

    public function testWithoutACooldownTheSameFindingComesAgain(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setCooldownMinutes(0);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(1, $this->planner()->plan($this->property));
        self::assertSame(1, $this->planner()->plan($this->property));
    }

    public function testSeveralFindingsInTheWindowBecomeOneMessage(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setDigestMinutes(60);
        $this->rules()->save($rule);

        $this->anomaly(FindingSeverity::Remarkable, 'Bad');
        $this->anomaly(FindingSeverity::Remarkable, 'Küche');

        // Zwei Befunde, eine Nachricht: Fünf einzelne in fünf Minuten liest niemand fünfmal.
        self::assertSame(1, $this->planner()->plan($this->property));

        $found = $this->queue()[0];
        self::assertSame(2, $found->getFindings());
        self::assertStringContainsString('Küche', $found->getBody());

        // Der nächste Lauf nimmt keinen der beiden ein zweites Mal auf.
        self::assertSame(0, $this->planner()->plan($this->property));
        self::assertSame(2, $this->queue()[0]->getFindings());
    }

    public function testTheQuietPeriodFollowsTheClockOfTheProperty(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $hour = (int) $this->now()->setTimezone(new \DateTimeZone($this->property->getTimezone()))->format('G');
        $rule->setQuietFromHour($hour);
        $rule->setQuietUntilHour(($hour + 1) % 24);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Remarkable);

        $this->planner()->plan($this->property);

        self::assertFalse($this->queue()[0]->isDue($this->now()));
    }

    public function testACriticalFindingIsNeverBundled(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setDigestMinutes(60);
        $this->rules()->save($rule);

        $this->anomaly(FindingSeverity::Remarkable, 'Bad');
        $this->anomaly(FindingSeverity::Critical, 'Küche');

        self::assertSame(2, $this->planner()->plan($this->property));
    }

    public function testDuringTheQuietPeriodTheMessageIsDeferredAndNotDropped(): void
    {
        $this->prepare();
        $rule = $this->rule();
        // Eine Ruhezeit, die zur laufenden Stunde beginnt und drei Stunden dauert: Der
        // Versand landet an ihrem Ende, egal wann die Prüfung läuft.
        $now = $this->localHour();
        $rule->setQuietFromHour($now);
        $rule->setQuietUntilHour(($now + 3) % 24);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Remarkable);

        self::assertSame(1, $this->planner()->plan($this->property));

        $found = $this->queue()[0];
        self::assertTrue($found->getState()->isOpen());
        self::assertGreaterThan($this->now(), $found->getEarliestAt());
    }

    public function testACriticalFindingIgnoresTheQuietPeriod(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $now = $this->localHour();
        $rule->setQuietFromHour($now);
        $rule->setQuietUntilHour(($now + 3) % 24);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Critical);

        $this->planner()->plan($this->property);

        self::assertTrue($this->queue()[0]->isDue($this->now()));
    }

    public function testADailyDigestGathersEverythingOpenOnce(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setDailyDigest(true);
        $rule->setMinimumSeverity(FindingSeverity::Info);
        $this->rules()->save($rule);

        $this->anomaly(FindingSeverity::Remarkable, 'Bad');
        $this->anomaly(FindingSeverity::Notice, 'Küche');

        self::assertSame(1, $this->planner()->plan($this->property));
        // Einmal täglich heißt einmal: Ein zweiter Lauf am selben Tag schreibt nichts.
        self::assertSame(0, $this->planner()->plan($this->property));

        $found = $this->queue()[0];
        self::assertStringContainsString('Bad', $found->getBody());
        self::assertStringContainsString('Küche', $found->getBody());
    }

    public function testADisabledChannelGetsNothing(): void
    {
        $this->prepare();
        $this->rule();
        $this->channel->setActive(false);
        $this->channels()->save($this->channel);
        $this->anomaly(FindingSeverity::Critical);

        self::assertSame(0, $this->planner()->plan($this->property));
    }

    public function testNoMessageCarriesASecretOrAPath(): void
    {
        $this->prepare();
        $this->rule();
        $this->anomaly(FindingSeverity::Critical);
        $this->planner()->plan($this->property);

        $found = $this->queue()[0];
        $text = $found->getSubject().' '.$found->getBody();

        // Was das Haus verlässt, trägt keine Zugangsdaten, keine Koordinaten und keinen
        // internen Pfad.
        self::assertStringNotContainsString('geheim', $text);
        self::assertStringNotContainsString('/var/www', $text);
        self::assertStringNotContainsString('src/', $text);
        self::assertDoesNotMatchRegularExpression('/\d{1,3}\.\d{6}/', $text);
    }

    public function testADailyDigestWithoutAnythingOpenWritesNothing(): void
    {
        $this->prepare();
        $rule = $this->rule();
        $rule->setDailyDigest(true);
        $this->rules()->save($rule);

        self::assertSame(0, $this->planner()->plan($this->property));
    }

    public function testThinDataIsSaidInTheMessage(): void
    {
        $this->prepare();
        $this->rule();
        $anomaly = $this->anomaly(FindingSeverity::Critical);
        $anomaly->continue($this->now(), $anomaly->getObservation(), 60.0);
        $this->service(AnomalyRepository::class)->save($anomaly);

        $this->planner()->plan($this->property);

        // Eine Auffälligkeit aus lückenhaften Daten wiegt weniger — und muss das sagen.
        self::assertStringContainsString('60', $this->queue()[0]->getBody());
    }

    public function testAConfiguredAddressBecomesTheLinkInTheMessage(): void
    {
        $this->prepare();
        $this->rule();
        $this->service(SettingRepository::class)->save(new Setting(
            'notification.base_url',
            'https://heizung.example/',
            SettingScope::Global,
            $this->now(),
        ));
        $this->anomaly(FindingSeverity::Critical);

        $this->planner()->plan($this->property);

        // Der Verweis ist die eingestellte Adresse und kein Dateipfad.
        $body = $this->queue()[0]->getBody();
        self::assertStringContainsString('https://heizung.example/hinweise', $body);
        self::assertStringNotContainsString('/var/www', $body);
    }

    public function testOutsideTheQuietPeriodTheMessageGoesOutAtOnce(): void
    {
        $this->prepare();
        $rule = $this->rule();
        // Eine Ruhezeit, die gerade nicht gilt: Sie darf nichts verschieben.
        $now = $this->localHour();
        $rule->setQuietFromHour(($now + 2) % 24);
        $rule->setQuietUntilHour(($now + 4) % 24);
        $this->rules()->save($rule);
        $this->anomaly(FindingSeverity::Remarkable);

        $this->planner()->plan($this->property);

        self::assertTrue($this->queue()[0]->isDue($this->now()));
    }

    private function prepare(): void
    {
        $this->property = $this->createProperty('Haus');
        $unit = $this->createUnit($this->property, 'Wohnung');
        $this->room = $this->createRoom($unit, 'Bad');

        $this->channel = new NotificationChannel($this->property, 'Postfach', NotificationChannelKind::Mail);
        $this->channel->setRecipient('wer@example.org');
        $this->channels()->save($this->channel);
    }

    /**
     * Eine Regel, die alles ab „auffällig" auf den einen Weg schickt.
     */
    private function rule(): NotificationRule
    {
        $rule = new NotificationRule($this->property, 'Alles Auffällige');
        $rule->addChannel($this->channel);
        $this->rules()->save($rule);

        return $rule;
    }

    private function anomaly(FindingSeverity $severity, string $room = 'Bad'): Anomaly
    {
        $anomaly = new Anomaly(
            $this->property,
            AnomalyKind::DeviceUnreachable,
            $severity,
            $this->now()->modify('-2 hours'),
            ['%device%' => 'Thermostat '.$room, '%minutes%' => '120', '%threshold%' => '60'],
        );
        $anomaly->setRoom($this->room);
        $this->service(AnomalyRepository::class)->save($anomaly);

        return $anomaly;
    }

    /**
     * @return list<Notification>
     */
    private function queue(): array
    {
        return $this->notifications()->findForProperty($this->property, null);
    }

    /**
     * Die laufende Stunde am Ort des Objekts — Ruhezeiten sind Ortszeit.
     */
    private function localHour(): int
    {
        return (int) $this->now()->setTimezone(new \DateTimeZone($this->property->getTimezone()))->format('G');
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    private function planner(): NotificationPlanner
    {
        return $this->service(NotificationPlanner::class);
    }

    private function notifications(): NotificationRepository
    {
        return $this->service(NotificationRepository::class);
    }

    private function rules(): NotificationRuleRepository
    {
        return $this->service(NotificationRuleRepository::class);
    }

    private function channels(): NotificationChannelRepository
    {
        return $this->service(NotificationChannelRepository::class);
    }
}
