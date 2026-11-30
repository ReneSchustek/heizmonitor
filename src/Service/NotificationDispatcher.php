<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use App\ValueObject\DispatchResult;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Schickt hinaus, was fällig ist.
 *
 * Ein Ausfall eines Wegs beeinträchtigt die übrigen nicht. Jede Nachricht steht für
 * sich; scheitert eine, geht die nächste trotzdem hinaus. Sonst hielte ein nicht
 * erreichbarer Server die ganze Schlange auf.
 *
 * Wiederholt wird mit wachsender Verzögerung und nur, wo es Aussicht hat. Ein
 * abgelehnter Schlüssel wird beim zweiten Versuch nicht angenommen; ihn zwanzigmal zu
 * schicken sperrt nur das Konto.
 *
 * Endgültig gescheitert heißt sichtbar, nicht verloren. Die Nachricht bleibt in der
 * Liste und lässt sich von Hand erneut in die Schlange stellen.
 *
 * Der Versand ist wiederholbar ohne Dublette. Eine bereits verschickte Nachricht wird
 * übersprungen; zwei Läufe gleichzeitig verschicken sie nicht zweimal.
 */
final readonly class NotificationDispatcher
{
    /** So oft wird ein wiederholbarer Fehlschlag erneut versucht. */
    private const string ATTEMPTS = 'notification.attempts';

    /** Minuten bis zur ersten Wiederholung; jede weitere wartet doppelt so lange. */
    private const string RETRY_MINUTES = 'notification.retry_minutes';

    /**
     * So viele Nachrichten gehen je Lauf hinaus; der Rest bleibt fällig für den nächsten.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int BATCH = 50;

    /** So lange hält ein Lauf die Schlange, bevor die Sperre von selbst verfällt. */
    private const int LOCK_SECONDS = 300;

    public function __construct(
        private NotificationRepository $notifications,
        private NotificationSender $sender,
        private SettingService $settings,
        private ClockInterface $clock,
        private LockFactory $locks,
    ) {
    }

    public function dispatch(): DispatchResult
    {
        // Ohne Sperre läsen zwei Läufe dieselben fälligen Nachrichten und schickten sie beide.
        $lock = $this->locks->createLock('notification-dispatch', self::LOCK_SECONDS);

        if (!$lock->acquire()) {
            return new DispatchResult(0, 0);
        }

        try {
            $moment = $this->clock->now();
            $sent = 0;
            $failed = 0;

            foreach ($this->notifications->findDue($moment, self::BATCH) as $notification) {
                // Viele tote Ziele dauern länger als die Sperre. Verfiele sie im Lauf, schickte ein
                // zweiter Lauf dieselben Einträge noch einmal.
                $lock->refresh();
                $this->deliver($notification, $moment) ? ++$sent : ++$failed;
            }

            return new DispatchResult($sent, $failed);
        } finally {
            $lock->release();
        }
    }

    /**
     * Schickt eine Nachricht und schreibt ihren Ausgang fest.
     */
    private function deliver(Notification $notification, \DateTimeImmutable $moment): bool
    {
        $notification->sending();
        $check = $this->sender->send(
            $notification->getChannel(),
            $notification->getSubject(),
            $notification->getBody(),
        );

        if ($check->successful) {
            $notification->sent($moment);
            $this->notifications->save($notification);

            return true;
        }

        $notification->failed(
            $check->message,
            $this->tryAgain($notification, $check->retryable),
            $this->nextAttemptAt($notification, $moment),
        );
        $this->notifications->save($notification);

        return false;
    }

    /**
     * Ob ein weiterer Versuch folgt.
     */
    private function tryAgain(Notification $notification, bool $retryable): bool
    {
        return $retryable && $notification->getAttempts() < max(1, $this->settings->getInt(self::ATTEMPTS));
    }

    /**
     * Wann der nächste Versuch frühestens läuft — mit jedem Fehlschlag doppelt so spät.
     */
    private function nextAttemptAt(Notification $notification, \DateTimeImmutable $moment): \DateTimeImmutable
    {
        $minutes = max(1, $this->settings->getInt(self::RETRY_MINUTES));
        // Nach sechs Verdopplungen ist Schluss: Bei vielen erlaubten Versuchen läge der nächste
        // sonst nach Tagen.
        $step = min(6, max(0, $notification->getAttempts() - 1));

        return $moment->modify(\sprintf('+%d minutes', $minutes * 2 ** $step));
    }
}
