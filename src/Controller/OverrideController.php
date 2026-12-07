<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\TemporaryOverride;
use App\Enum\OverrideEnding;
use App\Enum\OverrideKind;
use App\Enum\OverrideState;
use App\Form\TemporaryChangeType;
use App\Form\VacationType;
use App\Repository\RoomRepository;
use App\Repository\TemporaryOverrideRepository;
use App\Service\OverridePeriod;
use App\Service\OverrideRunner;
use App\Service\PropertyContext;
use App\Service\SuspendedSchedules;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Auszeiten: der Urlaub und der Handgriff zwischendurch.
 *
 * Beide sind dasselbe Muster mit verschiedenen Zeiträumen — Zustand merken,
 * abweichenden Wert setzen, nach Ablauf zurücksetzen. Sie stehen deshalb in einem
 * Controller und teilen sich die Anzeige.
 *
 * Gesetzt und zurückgestellt wird im Lauf, nicht hier. Ein Urlaub, der erst in drei
 * Wochen beginnt, kann nicht an einer Anfrage hängen; die Fälligkeit steht in der
 * Datenbank.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/auszeit')]
final class OverrideController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;
    use KnowsTheUser;

    public function __construct(
        private readonly TemporaryOverrideRepository $overrides,
        private readonly OverrideRunner $runner,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'overrides', methods: ['GET'])]
    public function index(PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'override.title']);
        }

        return $this->render('override/index.html.twig', [
            'property' => $property,
            'open' => $this->overrides->findOpenFor($property),
            'past' => array_values(array_filter(
                $this->overrides->findFor($property),
                static fn (TemporaryOverride $override): bool => !$override->getState()->isOpen(),
            )),
            'now' => $this->clock->now(),
        ]);
    }

    #[Route('/urlaub', name: 'override_vacation', methods: ['GET', 'POST'])]
    public function vacation(Request $request, PropertyContext $context, RoomRepository $rooms): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('overrides');
        }

        // In UTC, wie es auch gespeichert wird: Das Formular rechnet in die Zeitzone des
        // Objekts um und weist einen Wert mit abweichender Zone zurück.
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        // Die Vorbelegung des Formulars; jeder Wert lässt sich dort ändern.
        $override = new TemporaryOverride($property, '', OverrideKind::Vacation, $now, $now->modify('+7 days'));

        // Wer aus der Schnellaktionsleiste kommt, hat seine Zimmer bereits gewählt. Sie
        // hier noch einmal ankreuzen zu lassen wäre genau der Umweg, den die Leiste spart.
        $this->preselect($override, $request, $rooms);

        $form = $this->createForm(VacationType::class, $override, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->acceptable($form, $override)) {
            $override->setActor($this->actor());
            $this->overrides->save($override);
            $this->addFlash('success', 'override.created');

            return $this->redirectToRoute('override_show', ['id' => $override->getId()]);
        }

        return $this->render('override/vacation.html.twig', ['form' => $form, 'property' => $property]);
    }

    #[Route('/kurz', name: 'override_temporary', methods: ['GET', 'POST'])]
    public function temporary(Request $request, PropertyContext $context, OverridePeriod $periods): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('overrides');
        }

        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        // Die Vorbelegung des Formulars; jeder Wert lässt sich dort ändern.
        $override = new TemporaryOverride($property, '', OverrideKind::Temporary, $now, $now->modify('+2 hours'));
        $form = $this->createForm(TemporaryChangeType::class, $override, ['property' => $property]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->shape($form, $override, $periods, $now)) {
            $override->setActor($this->actor());
            $this->overrides->save($override);
            $this->addFlash('success', 'override.created');

            return $this->redirectToRoute('override_show', ['id' => $override->getId()]);
        }

        return $this->render('override/temporary.html.twig', ['form' => $form, 'property' => $property]);
    }

    #[Route('/{id}', name: 'override_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(TemporaryOverride $override, PropertyContext $context, SuspendedSchedules $schedules): Response
    {
        $this->assertProperty($override->getProperty(), $context);

        return $this->render('override/show.html.twig', [
            'override' => $override,
            'schedules' => $schedules->affectedBy($override, $this->runner->devicesOf($override)),
            'now' => $this->clock->now(),
        ]);
    }

    /**
     * Die Geräte, die die Auszeit betrifft — und, solange nichts gesetzt ist, die Vorschau.
     *
     * Auf einer eigenen Seite. Beides sind Tabellen über Geräte; die Angaben zur
     * Auszeit sind es nicht. Wer wissen will, bis wann sie läuft, müsste sonst an beiden
     * vorbeiscrollen.
     */
    #[Route('/{id}/technik', name: 'override_devices', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function devices(TemporaryOverride $override, PropertyContext $context): Response
    {
        $this->assertProperty($override->getProperty(), $context);
        $devices = $this->runner->devicesOf($override);

        return $this->render('override/devices.html.twig', [
            'override' => $override,
            // Die Vorschau steht erst dann, wenn noch nichts gesetzt ist: Danach zeigte sie
            // die Wirkung einer Aktion, die längst gelaufen ist.
            'plan' => OverrideState::Planned === $override->getState() ? $this->runner->preview($override, $devices) : null,
            'devices' => $devices,
        ]);
    }

    /**
     * Beendet eine Auszeit sofort — das stellt den Vorzustand wieder her.
     */
    #[Route('/{id}/beenden', name: 'override_stop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function stop(Request $request, TemporaryOverride $override, PropertyContext $context): Response
    {
        $this->assertProperty($override->getProperty(), $context);
        $this->assertCsrfToken($request, 'override_stop');

        if ($this->runner->stop($override, $this->clock->now())) {
            $this->addFlash('success', 'override.stopped');
        } else {
            $this->addFlash('warn', 'override.stop_pending');
        }

        return $this->redirectToRoute('override_show', ['id' => $override->getId()]);
    }

    /**
     * Nimmt einen offenen Hinweis zur Kenntnis. Er verschwindet nicht von selbst: Eine
     * Absenkung, die niemand beendet hat, soll niemand übersehen.
     */
    #[Route('/{id}/kenntnis', name: 'override_acknowledge', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acknowledge(Request $request, TemporaryOverride $override, PropertyContext $context): Response
    {
        $this->assertProperty($override->getProperty(), $context);
        $this->assertCsrfToken($request, 'override_acknowledge');

        $override->acknowledge($this->clock->now());
        $this->overrides->save($override);

        return $this->redirectToRoute('override_show', ['id' => $override->getId()]);
    }

    #[Route('/{id}/entfernen', name: 'override_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, TemporaryOverride $override, PropertyContext $context): Response
    {
        $this->assertProperty($override->getProperty(), $context);
        $this->assertCsrfToken($request, 'override_remove');

        if ($override->getState()->isDeviating()) {
            // An den Geräten steht noch der abweichende Wert. Die Auszeit zu löschen nähme
            // den einzigen Weg zurück, auf dem er wieder verschwindet.
            $this->addFlash('error', 'override.remove_refused');

            return $this->redirectToRoute('override_show', ['id' => $override->getId()]);
        }

        $this->overrides->remove($override);
        $this->addFlash('success', 'override.removed');

        return $this->redirectToRoute('overrides');
    }

    /**
     * Übernimmt eine mitgegebene Auswahl aus der Adresszeile.
     *
     * Ein Zimmer eines anderen Objekts wird übergangen, nicht abgewiesen: Eine Adresse aus
     * einem alten Lesezeichen soll die Maske öffnen, nicht auf eine Fehlerseite führen.
     */
    private function preselect(TemporaryOverride $override, Request $request, RoomRepository $rooms): void
    {
        /** @var array<int|string, mixed> $chosen */
        $chosen = $request->query->all('zimmer');

        foreach ($chosen as $id) {
            $room = is_numeric($id) ? $rooms->find((int) $id) : null;

            if (null !== $room && $room->getProperty()->getId() === $override->getProperty()->getId()) {
                $override->addRoom($room);
            }
        }
    }

    /**
     * Ob ein Urlaubszeitraum angelegt werden darf.
     *
     * Zwei Urlaube über dieselbe Wohnung sind kein Sonderfall, sondern ein Widerspruch:
     * Welcher Vorzustand beim Ende gälte, wäre nicht mehr zu sagen.
     *
     * @param FormInterface<TemporaryOverride> $form
     */
    private function acceptable(FormInterface $form, TemporaryOverride $override): bool
    {
        if ($override->getEndsAt() <= $override->getStartsAt()) {
            $form->get('endsAt')->addError(new FormError($this->message('override.bad_period')));

            return false;
        }

        if ($override->getEndsAt() <= $this->clock->now()) {
            $form->get('endsAt')->addError(new FormError($this->message('override.past_period')));

            return false;
        }

        if ($this->overrides->overlaps($override->getProperty(), $override->getKind(), $override->getStartsAt(), $override->getEndsAt())) {
            $form->get('startsAt')->addError(new FormError($this->message('override.overlaps')));

            return false;
        }

        return true;
    }

    /**
     * Macht aus den drei Angaben zum Ende und dem Bezug einen Zeitraum und einen Wert.
     *
     * @param FormInterface<TemporaryOverride> $form
     */
    private function shape(FormInterface $form, TemporaryOverride $override, OverridePeriod $periods, \DateTimeImmutable $now): bool
    {
        $ending = $form->get('ende')->getData();
        \assert($ending instanceof OverrideEnding);

        $minutes = $form->get('dauer')->getData();
        $moment = $form->get('zeitpunkt')->getData();
        $end = $periods->endOf(
            $override->getProperty(),
            $now,
            $ending,
            is_numeric($minutes) ? (int) $minutes : null,
            $moment instanceof \DateTimeImmutable ? $moment : null,
        );

        if (null === $end) {
            $form->get('ende')->addError(new FormError($this->message('override.no_end')));

            return false;
        }

        $amount = (float) $form->get('betrag')->getData();
        $relative = 'relative' === $form->get('bezug')->getData();

        $override->setStartsAt($now);
        $override->setEndsAt($end);
        $override->setCelsius($relative ? null : $amount);
        $override->setDelta($relative ? $amount : null);

        return true;
    }

    /**
     * Eine Prüfmeldung von Hand.
     *
     * Übersetzt wird hier und nicht in der Vorlage: Ein Fehler aus einer Prüfregel kommt
     * bereits übersetzt an, und zwei Wege zu derselben Anzeige liefen auseinander.
     */
    private function message(string $key): string
    {
        return $this->translator->trans($key, [], 'validators');
    }
}
