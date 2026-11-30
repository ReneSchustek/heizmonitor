<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\SettingType;
use App\Service\Demo\DemoInstaller;
use App\Service\Demo\DemoRemoval;
use App\Service\SettingCatalog;
use App\Service\SettingService;
use App\ValueObject\SettingGroup;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Einstellungen der Anwendung.
 *
 * Eine Gruppe, eine Seite. Dutzende Eingabefelder untereinander sind kein Formular,
 * sondern eine Wand: Wer die Abfragedauer ändern will, scrollt an Feldern vorbei, die ihn
 * nichts angehen. Die Übersicht führt auf die Gruppe, die Gruppe
 * trägt ihre Felder.
 *
 * Eingelesen wird über das Verzeichnis, nicht über die Anfrage: Was nicht beschrieben ist,
 * lässt sich auch nicht setzen. Ein Formularfeld mit erfundenem Namen legt damit keine
 * Einstellung an.
 */
#[Route('/einstellungen')]
#[IsGranted('ROLE_ADMIN')]
final class SettingController extends AbstractController
{
    use ChecksFormToken;
    use KnowsTheUser;

    #[Route('', name: 'settings', methods: ['GET'])]
    public function index(SettingCatalog $catalog, SettingService $settings, DemoInstaller $installer, DemoRemoval $removal): Response
    {
        return $this->render('settings/index.html.twig', [
            'sections' => $catalog->sections(),
            'settings' => $settings,
            'demo' => $removal->exists(),
            'real' => $installer->hasRealData(),
        ]);
    }

    #[Route('/{group}', name: 'settings_group', requirements: ['group' => '[a-z_]+'], methods: ['GET'])]
    public function group(SettingCatalog $catalog, SettingService $settings, string $group): Response
    {
        return $this->render('settings/group.html.twig', [
            'group' => $this->groupOrNotFound($catalog, $group),
            'groups' => $catalog->groups(),
            'settings' => $settings,
        ]);
    }

    /**
     * Gespeichert wird nur, was auf dieser Seite stand. Ginge das Formular über alle
     * Gruppen, setzte ein abgeschaltetes Kontrollkästchen einer ungeöffneten Gruppe deren
     * Wert zurück — ohne dass es jemand gesehen hätte.
     */
    #[Route('/{group}', name: 'settings_save', requirements: ['group' => '[a-z_]+'], methods: ['POST'])]
    public function save(Request $request, SettingCatalog $catalog, SettingService $settings, string $group): Response
    {
        $this->assertCsrfToken($request, 'settings_save');

        $submitted = $request->request->all('setting');
        $rejected = [];

        foreach ($this->groupOrNotFound($catalog, $group)->definitions as $definition) {
            $value = $this->submittedValue($definition->type, $submitted, $definition->key);

            if (null === $value || $value === $settings->raw($definition->key)) {
                continue;
            }

            try {
                $settings->set($definition->key, $value, $this->currentUser());
            } catch (\InvalidArgumentException) {
                $rejected[] = $definition->key;
            }
        }

        if ([] !== $rejected) {
            $this->addFlash('error', 'setting.rejected');
        } else {
            $this->addFlash('success', 'setting.saved');
        }

        return $this->redirectToRoute('settings_group', ['group' => $group]);
    }

    #[Route('/{key}/vorgabe', name: 'settings_reset', requirements: ['key' => '[a-z0-9_.]+'], methods: ['POST'])]
    public function reset(Request $request, SettingCatalog $catalog, SettingService $settings, string $key): Response
    {
        $this->assertCsrfToken($request, 'settings_reset');

        if (!$catalog->has($key)) {
            throw $this->createNotFoundException();
        }

        $settings->restoreDefault($key);
        $this->addFlash('success', 'setting.reset_done');

        return $this->redirectToRoute('settings_group', ['group' => $catalog->get($key)->group]);
    }

    /**
     * Eine unbekannte Gruppe ist keine leere Seite. Wer eine alte Adresse aufruft, soll
     * das erfahren, statt vor einem Formular ohne Felder zu sitzen.
     */
    private function groupOrNotFound(SettingCatalog $catalog, string $group): SettingGroup
    {
        if (!$catalog->hasGroup($group)) {
            throw $this->createNotFoundException();
        }

        return $catalog->group($group);
    }

    /**
     * Ein abgeschaltetes Kontrollkästchen schickt nichts mit. Gelesen wird deshalb je
     * beschriebener Einstellung und nicht je übermitteltem Feld — sonst bliebe ein
     * abgeschalteter Wert für immer eingeschaltet.
     *
     * @param array<string, mixed> $submitted
     */
    private function submittedValue(SettingType $type, array $submitted, string $key): ?string
    {
        if (SettingType::Boolean === $type) {
            return isset($submitted[$key]) ? 'true' : 'false';
        }

        $value = $submitted[$key] ?? null;

        return \is_string($value) ? trim($value) : null;
    }
}
