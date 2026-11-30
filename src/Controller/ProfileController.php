<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordType;
use App\Form\ProfileType;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Das eigene Konto: Anzeigename, Sprache, Zeitzone, Kennwort.
 */
final class ProfileController extends AbstractController
{
    use KnowsTheUser;

    /**
     * Das eigene Konto — und mit Kennung das eines anderen.
     *
     * Ob das erlaubt ist, entscheidet der Voter, nicht die Menüführung: Wer die Adresse
     * errät, kommt genauso hier an wie jemand, der auf einen Verweis geklickt hat.
     */
    #[Route('/profil', name: 'profile', methods: ['GET', 'POST'])]
    #[Route('/profil/{id}', name: 'profile_of', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, UserRepository $users, ?int $id = null): Response
    {
        $subject = $this->resolveSubject($users, $id);

        $this->denyAccessUnlessGranted(UserVoter::EDIT, $subject);

        $form = $this->createForm(ProfileType::class, $subject);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $users->save($subject);
            $this->addFlash('success', 'profile.saved');

            return $this->redirectToRoute(...$this->routeFor($subject, $id));
        }

        return $this->render('profile/edit.html.twig', [
            'form' => $form,
            'subject' => $subject,
        ]);
    }

    #[Route('/profil/kennwort', name: 'profile_password', methods: ['GET', 'POST'])]
    public function changePassword(
        Request $request,
        UserRepository $users,
        UserPasswordHasherInterface $hasher,
    ): Response {
        $user = $this->currentUser();

        $form = $this->createForm(ChangePasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newPassword = $form->get('newPassword')->getData();
            \assert(\is_string($newPassword));

            $user->setPassword($hasher->hashPassword($user, $newPassword));
            $users->save($user);

            $this->addFlash('success', 'profile.password.changed');

            return $this->redirectToRoute('profile');
        }

        return $this->render('profile/password.html.twig', ['form' => $form]);
    }

    private function resolveSubject(UserRepository $users, ?int $id): User
    {
        if (null === $id) {
            return $this->currentUser();
        }

        $subject = $users->find($id);

        if (!$subject instanceof User) {
            throw $this->createNotFoundException();
        }

        return $subject;
    }

    /**
     * Zurück auf dieselbe Adresse, von der die Änderung kam — sonst landete ein Verwalter
     * nach dem Speichern eines fremden Kontos in seinem eigenen.
     *
     * @return array{0: string, 1: array<string, int>}
     */
    private function routeFor(User $subject, ?int $id): array
    {
        if (null === $id) {
            return ['profile', []];
        }

        $subjectId = $subject->getId();
        \assert(null !== $subjectId);

        return ['profile_of', ['id' => $subjectId]];
    }
}
