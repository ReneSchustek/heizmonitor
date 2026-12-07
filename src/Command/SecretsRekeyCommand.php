<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\NotificationChannelRepository;
use App\Repository\SmartHomeConnectionRepository;
use App\Repository\UserRepository;
use App\Repository\WebhookRepository;
use App\Security\SecretCipher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Schlüsselt alle abgelegten Geheimnisse auf das aktuelle Anwendungsgeheimnis um.
 *
 * Ein Anwendungsgeheimnis wechselt man, wenn es abhandengekommen ist. Dann dürfen nicht alle
 * Konten ihren zweiten Faktor und alle Verbindungen ihr Kennwort verlieren; ohne diesen Weg
 * wäre `APP_SECRET` ein Wert, den man nie wieder anfassen kann.
 *
 * Zuerst kommt das neue Geheimnis in die Umgebung, dann wird der Befehl aufgerufen und das
 * alte verdeckt eingegeben. Der Befehl liest mit dem alten, schreibt mit dem neuen und lässt
 * liegen, was schon zum neuen gehört.
 */
#[AsCommand(name: 'app:secrets:rekey', description: 'Schlüsselt abgelegte Geheimnisse auf das aktuelle Anwendungsgeheimnis um.')]
final class SecretsRekeyCommand
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly SmartHomeConnectionRepository $connections,
        private readonly NotificationChannelRepository $channels,
        private readonly WebhookRepository $webhooks,
        private readonly SecretCipher $cipher,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nur zeigen, was zu tun wäre')]
        bool $dryRun = false,
    ): int {
        $previous = (string) $io->askHidden($this->translator->trans('console.secrets_rekey.ask'));

        if ('' === $previous) {
            $io->error($this->translator->trans('console.secrets_rekey.no_secret'));

            return Command::FAILURE;
        }

        // Von Hand erzeugt, und das mit Absicht: Der Dienst im Behälter trägt das aktuelle
        // Geheimnis. Für das bisherige gibt es keinen zweiten Dienst — es lebt nur für die
        // Dauer dieses Befehls.
        $previousCipher = new SecretCipher($previous);

        if ($previousCipher->fingerprint() === $this->cipher->fingerprint()) {
            $io->warning($this->translator->trans('console.secrets_rekey.same_secret'));

            return Command::SUCCESS;
        }

        $converted = 0;
        $unreadable = [];

        foreach ($this->storedSecrets() as $secret) {
            if (null === $secret['ciphertext'] || $this->cipher->knows($secret['ciphertext'])) {
                continue;
            }

            $plaintext = $previousCipher->decrypt($secret['ciphertext']);

            if (null === $plaintext) {
                $unreadable[] = $secret['label'];

                continue;
            }

            ++$converted;

            if (!$dryRun) {
                $secret['store']($this->cipher->encrypt($plaintext));
            }
        }

        return $this->report($io, $converted, $unreadable, $dryRun);
    }

    /**
     * Jedes Feld, in dem ein Geheimtext liegen kann, mit seiner Bezeichnung und dem Weg,
     * es neu abzulegen.
     *
     * Eine Aufzählung an einer Stelle. Eine Verbindung, die hier fehlt, verlöre beim
     * nächsten Wechsel ihr Kennwort — und fiele erst bei der nächsten Abfrage der Anlage auf.
     *
     * @return iterable<array{label: string, ciphertext: ?string, store: \Closure(string): void}>
     */
    private function storedSecrets(): iterable
    {
        foreach ($this->users->findAll() as $user) {
            $account = ['%name%' => $user->getUserIdentifier()];

            yield [
                'label' => $this->translator->trans('console.secrets_rekey.field.totp', $account),
                'ciphertext' => $user->getEncryptedTotpSecret(),
                'store' => function (string $ciphertext) use ($user): void {
                    $user->setEncryptedTotpSecret($ciphertext);
                    $this->users->save($user);
                },
            ];

            yield [
                'label' => $this->translator->trans('console.secrets_rekey.field.email_code', $account),
                'ciphertext' => $user->getEncryptedEmailAuthCode(),
                'store' => function (string $ciphertext) use ($user): void {
                    $user->setEncryptedEmailAuthCode($ciphertext);
                    $this->users->save($user);
                },
            ];
        }

        foreach ($this->connections->findAll() as $connection) {
            yield [
                'label' => $this->translator->trans('console.secrets_rekey.field.connection', ['%name%' => $connection->getName()]),
                'ciphertext' => $connection->getEncryptedPassword(),
                'store' => function (string $ciphertext) use ($connection): void {
                    $connection->setEncryptedPassword($ciphertext);
                    $this->connections->save($connection);
                },
            ];
        }

        foreach ($this->channels->findAll() as $channel) {
            yield [
                'label' => $this->translator->trans('console.secrets_rekey.field.channel', ['%name%' => $channel->getName()]),
                'ciphertext' => $channel->getEncryptedSecret(),
                'store' => function (string $ciphertext) use ($channel): void {
                    $channel->setEncryptedSecret($ciphertext);
                    $this->channels->save($channel);
                },
            ];
        }

        foreach ($this->webhooks->findAll() as $webhook) {
            yield [
                'label' => $this->translator->trans('console.secrets_rekey.field.webhook', ['%name%' => $webhook->getName()]),
                'ciphertext' => $webhook->getEncryptedSecret(),
                'store' => function (string $ciphertext) use ($webhook): void {
                    $webhook->setEncryptedSecret($ciphertext);
                    $this->webhooks->save($webhook);
                },
            ];
        }
    }

    /**
     * @param list<string> $unreadable Bezeichnungen der Geheimnisse, die keiner der beiden Schlüssel liest
     */
    private function report(SymfonyStyle $io, int $converted, array $unreadable, bool $dryRun): int
    {
        if ([] !== $unreadable) {
            // Teilfehler werden als Teilfehler gemeldet, und zwar mit Namen: Ein Geheimnis,
            // das sich mit keinem der beiden Schlüssel lesen lässt, gehört zu einem dritten.
            $io->listing($unreadable);
            $io->warning($this->translator->trans('console.secrets_rekey.partly', [
                '%converted%' => $converted,
                '%unreadable%' => \count($unreadable),
            ]));

            return Command::FAILURE;
        }

        $io->success($this->translator->trans(
            $dryRun ? 'console.secrets_rekey.would' : 'console.secrets_rekey.done',
            ['%count%' => $converted],
        ));

        return Command::SUCCESS;
    }
}
