<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\HeatingSchedule;
use App\Entity\ScheduleEntry;
use App\Form\HeatingScheduleType;
use App\Repository\HeatingScheduleRepository;
use App\Repository\ScheduleEntryRepository;
use App\Service\PropertyContext;
use App\Service\ScheduleForecast;
use App\Service\ScheduleWeek;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Die Zeitpläne: anlegen, ändern, anhalten, fortsetzen.
 *
 * Kein Steuerbefehl aus dem Controller heraus. Geschaltet wird im Lauf des Planers, und
 * der geht seinerseits über den Steuerungsdienst. Hier wird nur festgelegt, was gelten soll.
 *
 * Anhalten ist kein Löschen. Ein angehaltener Plan bleibt mit allen Umschaltpunkten
 * stehen — wer einen Plan für den Sommer aussetzt, will ihn im Herbst wiederhaben.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/zeitplan')]
final class HeatingScheduleController extends AbstractController
{
    use ChecksFormToken;
    use ChecksProperty;

    public function __construct(
        private readonly HeatingScheduleRepository $schedules,
    ) {
    }

    #[Route('', name: 'schedules', methods: ['GET'])]
    public function index(PropertyContext $context, ScheduleForecast $forecast): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->render('structure/no_property.html.twig', ['heading' => 'schedule.title']);
        }

        return $this->render('schedule/index.html.twig', [
            'property' => $property,
            'schedules' => $this->schedules->findFor($property),
            'upcoming' => $forecast->upcoming($property),
        ]);
    }

    #[Route('/neu', name: 'schedule_new', methods: ['GET', 'POST'])]
    public function create(Request $request, PropertyContext $context): Response
    {
        $property = $context->current();

        if (null === $property) {
            return $this->redirectToRoute('schedules');
        }

        return $this->save($request, new HeatingSchedule($property, ''), 'schedule.created');
    }

    #[Route('/{id}', name: 'schedule_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(HeatingSchedule $schedule, PropertyContext $context, ScheduleWeek $week, ScheduleForecast $forecast): Response
    {
        $this->assertProperty($schedule->getProperty(), $context);

        return $this->render('schedule/show.html.twig', [
            'schedule' => $schedule,
            'week' => $week->of($schedule),
            'hours' => $week->hours(),
            'upcoming' => array_values(array_filter(
                $forecast->upcoming($schedule->getProperty()),
                static fn ($point): bool => $point->schedule->getId() === $schedule->getId(),
            )),
        ]);
    }

    #[Route('/{id}/bearbeiten', name: 'schedule_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function change(Request $request, HeatingSchedule $schedule, PropertyContext $context): Response
    {
        $this->assertProperty($schedule->getProperty(), $context);

        return $this->save($request, $schedule, 'schedule.saved');
    }

    #[Route('/{id}/entfernen', name: 'schedule_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, HeatingSchedule $schedule, PropertyContext $context): Response
    {
        $this->assertProperty($schedule->getProperty(), $context);
        $this->assertCsrfToken($request, 'schedule_remove');

        // An einem Plan hängen keine Messwerte: Was er geschaltet hat, steht in der
        // Historie und bleibt dort stehen.
        $this->schedules->remove($schedule);
        $this->addFlash('success', 'schedule.removed');

        return $this->redirectToRoute('schedules');
    }

    /**
     * Hält einen Plan an oder setzt ihn fort.
     */
    #[Route('/{id}/umschalten', name: 'schedule_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(Request $request, HeatingSchedule $schedule, PropertyContext $context): Response
    {
        $this->assertProperty($schedule->getProperty(), $context);
        $this->assertCsrfToken($request, 'schedule_toggle');

        $schedule->setActive(!$schedule->isActive());
        $this->schedules->save($schedule);
        $this->addFlash('success', $schedule->isActive() ? 'schedule.resumed' : 'schedule.paused');

        return $this->redirectToRoute('schedule_show', ['id' => $schedule->getId()]);
    }

    /**
     * Verschiebt einen Umschaltpunkt auf eine andere Uhrzeit — das Ziehen in der
     * Wochenansicht.
     *
     * Nur die Uhrzeit, nicht der Tag. Ein Punkt mit dem Muster „Mo–Fr" steht in fünf
     * Spalten; ihn in eine sechste zu ziehen müsste das Muster auftrennen, und aus einer
     * Zeile würden ungefragt zwei. Der Tag wird im Formular geändert, wo sichtbar ist, was
     * daraus wird.
     */
    #[Route('/{id}/punkt/{entry}/zeit', name: 'schedule_entry_time', requirements: ['id' => '\d+', 'entry' => '\d+'], methods: ['POST'])]
    public function moveEntry(
        Request $request,
        HeatingSchedule $schedule,
        ScheduleEntry $entry,
        PropertyContext $context,
        ScheduleEntryRepository $entries,
    ): Response {
        $this->assertProperty($schedule->getProperty(), $context);
        $this->assertCsrfToken($request, 'schedule_entry_time');

        if ($entry->getSchedule()?->getId() !== $schedule->getId()) {
            throw $this->createNotFoundException();
        }

        $time = $request->request->getString('zeit');

        if (1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $entry->setTime($time);
        $entries->save($entry);

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    private function save(Request $request, HeatingSchedule $schedule, string $message): Response
    {
        $form = $this->createForm(HeatingScheduleType::class, $schedule, ['property' => $schedule->getProperty()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $this->changedRows($request, $schedule)) {
            // Eine Zeile mehr oder weniger ist noch keine Entscheidung: Das Formular kommt
            // ungeprüft und ungespeichert zurück, mit dem, was schon darin stand.
            return $this->showForm($schedule);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->schedules->save($schedule);
            $this->addFlash('success', $message);

            return $this->redirectToRoute('schedule_show', ['id' => $schedule->getId()]);
        }

        return $this->render('schedule/form.html.twig', [
            'form' => $form,
            'schedule' => $schedule,
        ]);
    }

    /**
     * Fügt eine Zeile hinzu oder nimmt eine weg — ohne JavaScript und ohne zu speichern.
     *
     * @return bool ob das Formular deshalb noch einmal gezeigt wird
     */
    private function changedRows(Request $request, HeatingSchedule $schedule): bool
    {
        if ($request->request->has('punkt_mehr')) {
            $schedule->addEntry(new ScheduleEntry());

            return true;
        }

        if (!$request->request->has('punkt_weg')) {
            return false;
        }

        $entries = $schedule->getEntries()->toArray();
        $index = $request->request->getInt('punkt_weg');

        if (\array_key_exists($index, $entries)) {
            $schedule->removeEntry($entries[$index]);
        }

        return true;
    }

    /**
     * Baut das Formular neu auf, damit die geänderte Zahl der Zeilen darin erscheint.
     */
    private function showForm(HeatingSchedule $schedule): Response
    {
        return $this->render('schedule/form.html.twig', [
            'form' => $this->createForm(HeatingScheduleType::class, $schedule, ['property' => $schedule->getProperty()]),
            'schedule' => $schedule,
        ]);
    }
}
