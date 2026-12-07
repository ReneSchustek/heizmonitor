<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\SmartHomeConnection;
use App\Repository\SmartHomeConnectionRepository;
use App\Service\DeviceDiscovery;
use App\ValueObject\DeviceOffer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Zeigt, welche Geräte eine Anlage meldet.
 *
 * Er übernimmt nichts, denn was in die Anwendung aufgenommen wird, entscheidet ein Mensch.
 * Der Befehl zeigt nur, was die Anlage hergibt, etwa wenn die Oberfläche nichts anzeigt und
 * unklar ist, ob es an der Anlage liegt oder an der Anwendung.
 */
#[AsCommand(name: 'app:devices:discover', description: 'Zeigt die Geräte, die eine Anlage meldet. Übernommen wird nichts.')]
final class DevicesDiscoverCommand
{
    public function __construct(
        private readonly SmartHomeConnectionRepository $connections,
        private readonly DeviceDiscovery $discovery,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Kennung der Verbindung')]
        int $connection,
    ): int {
        $found = $this->connections->find($connection);

        if (!$found instanceof SmartHomeConnection) {
            $io->error($this->translator->trans('console.devices_discover.no_connection'));

            return Command::FAILURE;
        }

        $offers = $this->discovery->offers($found);

        if ([] === $offers) {
            $io->warning($this->translator->trans('console.devices_discover.nothing'));

            return Command::SUCCESS;
        }

        $io->table(
            array_map($this->translator->trans(...), [
                'console.devices_discover.column.id',
                'console.devices_discover.column.name',
                'console.devices_discover.column.model',
                'console.devices_discover.column.capabilities',
                'console.devices_discover.column.known',
            ]),
            array_map($this->row(...), $offers),
        );

        return Command::SUCCESS;
    }

    /**
     * @return array{string, string, string, string, string}
     */
    private function row(DeviceOffer $offer): array
    {
        return [
            $offer->candidate->externalId,
            $offer->candidate->name,
            $offer->candidate->model,
            (string) \count($offer->candidate->capabilities),
            $this->translator->trans($offer->isAdopted() ? 'console.devices_discover.yes' : 'console.devices_discover.no'),
        ];
    }
}
