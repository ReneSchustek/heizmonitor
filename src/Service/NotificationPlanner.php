<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Anomaly;
use App\Entity\Notification;
use App\Entity\NotificationChannel;
use App\Entity\NotificationRule;
use App\Entity\Property;
use App\Enum\FindingSeverity;
use App\Repository\AnomalyRepository;
use App\Repository\NotificationRepository;
use App\Repository\NotificationRuleRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * Aus offenen Auffälligkeiten werden Nachrichten — oder eben keine.
 *
 * Die Gefahr ist die Menge. Ein Thermostat mit schwacher Batterie darf nicht stündlich
 * melden. Drei Schrauben halten dagegen: die Sperrfrist verhindert die Wiederholung, das
 * Sammelfenster fasst mehrere Befunde zu einer Nachricht, die Ruhezeit verschiebt den
 * Versand.
 *
 * Zurückgestellt heißt nicht verworfen. Außerhalb des Sendefensters bekommt die
 * Nachricht einen späteren frühesten Versandzeitpunkt und geht danach hinaus. Eine
 * verlorene Nachricht ist schlimmer als eine späte.
 *
 * Kritisches geht sofort und einzeln. Es wartet auf keine Ruhezeit und auf kein
 * Sammelfenster.
 *
 * Der Planer verschickt nichts. Er schreibt die Warteschlange; der Versand ist ein
 * eigener Lauf, damit ein hängender Server keinen Prüflauf aufhält.
 */
final readonly class NotificationPlanner
{
    public function __construct(
        private AnomalyRepository $anomalies,
        private NotificationRuleRepository $rules,
        private NotificationRepository $notifications,
        private NotificationComposer $composer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Plant den Versand für ein Objekt.
     *
     * @return int wie viele Nachrichten neu entstanden sind
     *
     * @phpstan-impure
     */
    public function plan(Property $property): int
    {
        $moment = $this->clock->now();
        $rules = $this->rules->findForProperty($property);
        $open = $this->anomalies->findOpenAtLeast($property, FindingSeverity::byWeight());
        $written = 0;

        foreach ($rules as $rule) {
            $written += $rule->isDailyDigest()
                ? $this->planDigest($rule, $property, $open, $moment)
                : $this->planSingles($rule, $property, $open, $moment);
        }

        return $written;
    }

    /**
     * Ein Anlass, eine Nachricht je Weg — mit Sperrfrist, Sammelfenster und Ruhezeit.
     *
     * @param list<Anomaly> $open
     */
    private function planSingles(NotificationRule $rule, Property $property, array $open, \DateTimeImmutable $moment): int
    {
        $written = 0;

        foreach ($open as $anomaly) {
            if (!$rule->covers($anomaly->getKind(), $anomaly->getSeverity())) {
                continue;
            }

            foreach ($this->channelsOf($rule) as $channel) {
                $written += $this->write($rule, $channel, $property, $anomaly, $moment) ? 1 : 0;
            }
        }

        return $written;
    }

    /**
     * Einmal täglich alles Offene — eine Nachricht je Weg.
     *
     * @param list<Anomaly> $open
     */
    private function planDigest(NotificationRule $rule, Property $property, array $open, \DateTimeImmutable $moment): int
    {
        $covered = array_values(array_filter(
            $open,
            static fn (Anomaly $anomaly): bool => $rule->covers($anomaly->getKind(), $anomaly->getSeverity()),
        ));

        if ([] === $covered) {
            return 0;
        }

        // Der Abdruck trägt den Tag: So entsteht die Tageszusammenfassung genau einmal,
        // gleich wie oft der Lauf an diesem Tag anschlägt.
        $fingerprint = $this->hash('digest', (string) $rule->getId(), $this->localTime($property, $moment)->format('Y-m-d'));
        $written = 0;

        foreach ($this->channelsOf($rule) as $channel) {
            if ($this->notifications->existsSince($channel, $fingerprint, $moment->modify('-2 days'))) {
                continue;
            }

            // Formuliert wird je Weg: Zwei Empfänger dürfen verschiedene Sprachen haben.
            [$subject, $body] = $this->composer->digestOf($property, $covered, $channel->getLocale());

            $notification = new Notification(
                $property,
                $channel,
                $subject,
                $body,
                $fingerprint,
                $moment,
                $this->digestTime($rule, $property, $moment),
            );
            $notification->setRule($rule);
            $this->notifications->save($notification);
            ++$written;
        }

        return $written;
    }

    /**
     * Schreibt eine Nachricht — oder legt den Befund in eine wartende.
     *
     * @return bool ob eine neue Nachricht entstanden ist
     */
    private function write(
        NotificationRule $rule,
        NotificationChannel $channel,
        Property $property,
        Anomaly $anomaly,
        \DateTimeImmutable $moment,
    ): bool {
        $fingerprint = $this->fingerprintOf($rule, $anomaly);

        if ($this->silenced($rule, $channel, $fingerprint, $moment)) {
            return false;
        }

        $locale = $channel->getLocale();
        $subject = $this->composer->subjectOf($anomaly, $locale);
        $body = $this->composer->bodyOf($anomaly, $locale);
        $collecting = $this->collecting($rule, $channel, $anomaly, $moment);

        if ($collecting instanceof Notification) {
            // Ohne Sperrfrist kommt derselbe Anlass bei jedem Lauf; er steht nur einmal darin.
            if ($collecting->carries($fingerprint)) {
                return false;
            }

            // Der Betreff wird zum Sammelbetreff, der Befund kommt als Zeile darunter: Fünf
            // einzelne Nachrichten in fünf Minuten liest niemand fünfmal.
            $collecting->absorb(
                $this->composer->digestSubject($property, $collecting->getFindings() + 1, $locale),
                $collecting->getBody()."\n".$this->composer->lineOf($anomaly, $locale),
                $fingerprint,
            );
            $this->notifications->save($collecting);

            return false;
        }

        $notification = new Notification(
            $property,
            $channel,
            $subject,
            $body,
            $fingerprint,
            $moment,
            $this->earliest($rule, $anomaly, $moment),
        );
        $notification->setRule($rule);
        $this->notifications->save($notification);

        return true;
    }

    /**
     * Ob dieselbe Meldung innerhalb der Sperrfrist schon entstand.
     */
    private function silenced(
        NotificationRule $rule,
        NotificationChannel $channel,
        string $fingerprint,
        \DateTimeImmutable $moment,
    ): bool {
        $minutes = $rule->getCooldownMinutes();

        if (0 === $minutes) {
            return false;
        }

        return $this->notifications->existsSince(
            $channel,
            $fingerprint,
            $moment->modify(\sprintf('-%d minutes', $minutes)),
        );
    }

    /**
     * Die wartende Nachricht, in die dieser Befund noch hineingeht.
     *
     * Kritisches wird nie zusammengefasst — es geht einzeln hinaus.
     */
    private function collecting(
        NotificationRule $rule,
        NotificationChannel $channel,
        Anomaly $anomaly,
        \DateTimeImmutable $moment,
    ): ?Notification {
        $minutes = $rule->getDigestMinutes();

        if (0 === $minutes || FindingSeverity::Critical === $anomaly->getSeverity()) {
            return null;
        }

        return $this->notifications->findCollecting(
            $rule,
            $channel,
            $moment->modify(\sprintf('-%d minutes', $minutes)),
            $moment,
        );
    }

    /**
     * Der früheste Versandzeitpunkt — Sammelfenster und Ruhezeit schieben ihn.
     *
     * Kritisches wird nicht geschoben. Es geht sofort hinaus, und weil es damit sofort
     * fällig ist, sammelt sich auch nichts mehr in ihm.
     *
     * Eine Sammelnachricht wartet, bis ihr Fenster zu ist. Gäbe sie sofort hinaus, wäre
     * der zweite Befund von fünf Minuten später eine zweite Nachricht — und das Fenster hätte
     * nichts gesammelt.
     */
    private function earliest(NotificationRule $rule, Anomaly $anomaly, \DateTimeImmutable $moment): \DateTimeImmutable
    {
        if (FindingSeverity::Critical === $anomaly->getSeverity()) {
            return $moment;
        }

        $cursor = $rule->getDigestMinutes() > 0
            ? $moment->modify(\sprintf('+%d minutes', $rule->getDigestMinutes()))
            : $moment;

        // Ruhezeiten meinen die Uhr am Objekt, nicht die des Servers.
        $local = $this->localTime($anomaly->getProperty(), $cursor);

        if (!$rule->hasQuietHours() || !$rule->isQuietAt((int) $local->format('G'))) {
            return $cursor;
        }

        // Zum Ende der Ruhezeit — heute, sonst morgen. Eine Ruhezeit kann nie den ganzen Tag
        // umfassen: Sind Anfang und Ende gleich, gilt sie nie.
        $end = $local->setTime((int) $rule->getQuietUntilHour(), 0);

        return ($end > $local ? $end : $end->modify('+1 day'))->setTimezone($cursor->getTimezone());
    }

    /**
     * Der Zeitpunkt der Tageszusammenfassung — heute, sonst morgen.
     */
    private function digestTime(NotificationRule $rule, Property $property, \DateTimeImmutable $moment): \DateTimeImmutable
    {
        $local = $this->localTime($property, $moment);
        $today = $local->setTime($rule->getDailyDigestHour(), 0);

        return ($today >= $local ? $today : $today->modify('+1 day'))->setTimezone($moment->getTimezone());
    }

    private function localTime(Property $property, \DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone(new \DateTimeZone($property->getTimezone()));
    }

    /**
     * @return list<NotificationChannel>
     */
    private function channelsOf(NotificationRule $rule): array
    {
        return array_values(array_filter(
            $rule->getChannels()->toArray(),
            static fn (NotificationChannel $channel): bool => $channel->isActive(),
        ));
    }

    /**
     * Der Abdruck des Anlasses.
     *
     * Über die Kennungen und nicht über den Text. Ein Text, der die Dauer nennt, ändert
     * sich mit jeder Minute — dann griffe keine Sperre.
     */
    private function fingerprintOf(NotificationRule $rule, Anomaly $anomaly): string
    {
        return $this->hash('anomaly', (string) $rule->getId(), (string) $anomaly->getId());
    }

    private function hash(string ...$parts): string
    {
        return hash('sha256', implode('|', $parts));
    }
}
