<?php

declare(strict_types=1);

namespace App\Integration\Notification;

use App\Enum\NotificationChannelKind;
use App\Port\Dto\Notification;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use App\Port\NotificationProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * Versand über den Postausgang der Anwendung.
 *
 * Die Zugangsdaten stehen in `MAILER_DSN` und nicht am Weg. Ein Postausgang gehört zur
 * Umgebung wie die Datenbank; ihn je Weg einzutragen hieße, dasselbe Kennwort mehrfach zu
 * pflegen.
 *
 * Nur Text, kein HTML. Eine Benachrichtigung ist eine Zeile Sachverhalt und ein Verweis;
 * ein gestaltetes Schreiben dafür wäre Aufwand für nichts.
 *
 * Die Ausnahme nennt keinen Empfänger. Sie landet im Protokoll, und eine Adresse ist ein
 * personenbezogenes Datum.
 */
final readonly class MailNotificationProvider implements NotificationProviderInterface
{
    /** Erfüllt die Schnittstelle; der Versand über den Mailer liest den Wert nicht. */
    private const int TIMEOUT = 10;

    public function __construct(
        private MailerInterface $mailer,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $sender,
    ) {
    }

    public function name(): string
    {
        return 'E-Mail';
    }

    public function timeout(): int
    {
        return self::TIMEOUT;
    }

    public function supports(string $channel): bool
    {
        return NotificationChannelKind::Mail->value === $channel;
    }

    public function send(Notification $notification): void
    {
        try {
            $this->mailer->send((new Email())
                ->from($this->sender)
                ->to($notification->recipient)
                ->subject($notification->subject)
                ->text($notification->body));
        } catch (RfcComplianceException $failure) {
            throw new UnexpectedResponseException('Die Empfängeradresse ist keine gültige Mailadresse.', ['channel' => NotificationChannelKind::Mail->value], $failure);
        } catch (TransportExceptionInterface $failure) {
            throw new NotReachableException('Der Postausgang hat die Nachricht nicht angenommen.', ['channel' => NotificationChannelKind::Mail->value], $failure);
        }
    }
}
