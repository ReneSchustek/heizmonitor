<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration;

use App\Integration\Notification\MailNotificationProvider;
use App\Port\Dto\Notification;
use App\Port\Exception\NotReachableException;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Der Versand über den Postausgang.
 *
 * Nur Text, kein HTML. Eine Benachrichtigung ist eine Zeile Sachverhalt und ein Verweis;
 * ein gestaltetes Schreiben dafür wäre Aufwand für nichts.
 *
 * Die Ausnahme nennt keinen Empfänger. Sie landet im Protokoll, und eine Adresse ist ein
 * personenbezogenes Datum.
 */
#[CoversClass(MailNotificationProvider::class)]
final class MailNotificationProviderTest extends TestCase
{
    public function testItServesTheMailChannelAndNamesItself(): void
    {
        $provider = new MailNotificationProvider($this->keepingMailer(), 'heizmonitor@example.org');

        self::assertTrue($provider->supports('mail'));
        self::assertFalse($provider->supports('ntfy'));
        self::assertSame('E-Mail', $provider->name());
        self::assertGreaterThan(0, $provider->timeout());
    }

    public function testTheMessageCarriesSenderRecipientSubjectAndText(): void
    {
        // Unmittelbar hier und nicht hinter einem Erbauer: Nur so kennt der Typprüfer die
        // Eigenschaft, in der die Nachricht liegen bleibt.
        $mailer = new class implements MailerInterface {
            public ?RawMessage $sent = null;

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent = $message;
            }
        };
        $provider = new MailNotificationProvider($mailer, 'heizmonitor@example.org');

        $provider->send(new Notification('mail', 'wer@example.org', 'Betreff', 'Der Text.'));

        $sent = $mailer->sent;
        self::assertInstanceOf(Email::class, $sent);
        self::assertSame('Betreff', $sent->getSubject());
        self::assertSame('Der Text.', $sent->getTextBody());
        // Kein HTML: Ein gestaltetes Schreiben ist in jedem zweiten Programm kaputt.
        self::assertNull($sent->getHtmlBody());
        self::assertSame('heizmonitor@example.org', $sent->getFrom()[0]->getAddress());
        self::assertSame('wer@example.org', $sent->getTo()[0]->getAddress());
    }

    public function testAPostboxThatRefusesIsReportedWithoutTheRecipient(): void
    {
        $provider = new MailNotificationProvider($this->failingMailer(), 'heizmonitor@example.org');

        try {
            $provider->send(new Notification('mail', 'wer@example.org', 'Betreff', 'Der Text.'));
            self::fail('Ein abgelehnter Versand muss gemeldet werden.');
        } catch (NotReachableException $failure) {
            // Wiederholbar: Ein Postausgang, der gerade nicht antwortet, antwortet gleich
            // vielleicht wieder.
            self::assertTrue($failure->isRetryable());
            self::assertStringNotContainsString('wer@example.org', $failure->getMessage());
            self::assertStringNotContainsString(
                'wer@example.org',
                json_encode($failure->context(), \JSON_THROW_ON_ERROR),
            );
        }
    }

    public function testAnUnusableAddressIsReportedAsAFailureOfThisChannel(): void
    {
        $provider = new MailNotificationProvider($this->keepingMailer(), 'heizmonitor@example.org');

        $this->expectException(UnexpectedResponseException::class);

        $provider->send(new Notification('mail', 'keine Adresse', 'Betreff', 'Der Text.'));
    }

    /**
     * Ein Postausgang, der die Nachricht behält, statt sie zu verschicken.
     */
    private function keepingMailer(): MailerInterface
    {
        return new class implements MailerInterface {
            public ?RawMessage $sent = null;

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent = $message;
            }
        };
    }

    /**
     * Ein Postausgang, der jede Nachricht ablehnt.
     */
    private function failingMailer(): MailerInterface
    {
        return new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new TransportException('Der Server antwortet nicht.');
            }
        };
    }
}
