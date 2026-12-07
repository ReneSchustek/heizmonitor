<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Property;
use App\Enum\BackupScope;
use App\Repository\PropertyRepository;
use App\Service\Backup\BackupSeal;
use App\Service\Backup\BackupService;
use App\Service\Backup\PurgeService;
use App\Service\Backup\RestoreService;
use Monolog\Attribute\WithMonologChannel;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Sicherung, Wiederherstellung und vollständige Löschung.
 *
 * Wiederherstellung und Löschung geschehen nicht mit einem Klick. Die Wiederherstellung
 * überschreibt alles, die Löschung entfernt alles; beide zeigen erst, was geschähe, und
 * fragen dann.
 *
 * Die zweite Bestätigung der Löschung ist der Name des Objekts. Ein „ja" klickt man aus
 * Versehen; einen Namen abzuschreiben, während daneben steht, was verloren geht, tut man
 * nicht nebenbei.
 *
 * Die Sicherungen liegen außerhalb des Webverzeichnisses und gehen nur über diesen
 * Endpunkt hinaus.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/sicherung')]
#[WithMonologChannel('backup')]
final class BackupController extends AbstractController
{
    use ChecksFormToken;

    public function __construct(
        private readonly BackupService $backups,
        private readonly PurgeService $purge,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'backups', methods: ['GET'])]
    public function index(PropertyRepository $properties): Response
    {
        return $this->render('backup/index.html.twig', [
            'backups' => array_map(
                static fn (string $name): array => ['name' => $name, 'sealed' => BackupSeal::isSealed($name)],
                $this->backups->existing(),
            ),
            'purgeable' => $this->purge->preview(),
            'property' => $properties->findAllOrdered()[0] ?? null,
        ]);
    }

    #[Route('/anlegen', name: 'backup_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->assertCsrfToken($request, 'backup_create');
        $scope = BackupScope::tryFrom($request->request->getString('umfang')) ?? BackupScope::Full;

        try {
            $this->backups->create($scope);
            $this->addFlash('success', 'backup.created');
        } catch (\RuntimeException $failure) {
            // Die Meldung in der Oberfläche bleibt allgemein; die Ursache gehört ins Protokoll,
            // sonst weiß niemand, warum die Sicherung fehlt.
            $this->logger->error('Sicherung ({scope}) fehlgeschlagen.', ['scope' => $scope->value, 'exception' => $failure]);
            $this->addFlash('error', 'backup.failed');
        }

        return $this->redirectToRoute('backups');
    }

    #[Route('/{name}/datei', name: 'backup_download', requirements: ['name' => '[\w.-]+'], methods: ['GET'])]
    public function download(string $name): Response
    {
        $path = $this->backups->pathOf($name);

        if (null === $path) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($path));

        return $response;
    }

    #[Route('/{name}/entfernen', name: 'backup_remove', requirements: ['name' => '[\w.-]+'], methods: ['POST'])]
    public function remove(Request $request, string $name): Response
    {
        $this->assertCsrfToken($request, 'backup_remove');
        $this->backups->remove($name);
        $this->addFlash('success', 'backup.removed');

        return $this->redirectToRoute('backups');
    }

    /**
     * Die Vorschau vor dem Einspielen — was darin ist und was verloren ginge.
     */
    #[Route('/{name}/vorschau', name: 'backup_preview', requirements: ['name' => '[\w.-]+'], methods: ['GET'])]
    public function preview(string $name, RestoreService $restore): Response
    {
        $path = $this->backups->pathOf($name);

        if (null === $path) {
            throw $this->createNotFoundException();
        }

        return $this->render('backup/preview.html.twig', [
            'name' => $name,
            'preview' => $restore->inspect($path),
        ]);
    }

    #[Route('/{name}/einspielen', name: 'backup_restore', requirements: ['name' => '[\w.-]+'], methods: ['POST'])]
    public function restore(Request $request, string $name, RestoreService $restore): Response
    {
        $this->assertCsrfToken($request, 'backup_restore');
        $path = $this->backups->pathOf($name);

        if (null === $path) {
            throw $this->createNotFoundException();
        }

        try {
            $manifest = $restore->inspect($path)->manifest;
            $restore->restore($path);
            $this->addFlash('success', 'backup.restored');

            if (null !== $manifest && $restore->needsMigration($manifest)) {
                $this->addFlash('warn', 'backup.migrate_needed');
            }
        } catch (\RuntimeException $failure) {
            $this->logger->error('Wiederherstellung aus {file} fehlgeschlagen.', ['file' => $name, 'exception' => $failure]);
            $this->addFlash('error', 'backup.restore_failed');

            return $this->redirectToRoute('backup_preview', ['name' => $name]);
        }

        return $this->redirectToRoute('backups');
    }

    /**
     * Die vollständige Löschung — zwei Bestätigungen, die zweite ist der Objektname.
     */
    #[Route('/leeren', name: 'backup_purge', methods: ['POST'])]
    public function empty(Request $request, PropertyRepository $properties): Response
    {
        $this->assertCsrfToken($request, 'backup_purge');
        $property = $properties->findAllOrdered()[0] ?? null;

        // Ohne Objekt gibt es keinen Namen abzuschreiben, dann genügt die erste Bestätigung.
        if ($property instanceof Property && $request->request->getString('name') !== $property->getName()) {
            $this->addFlash('error', 'backup.purge_name_wrong');

            return $this->redirectToRoute('backups');
        }

        $this->purge->purge();
        $this->addFlash('success', 'backup.purged');

        return $this->redirectToRoute('backups');
    }
}
