<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\HeatingProfile;
use App\Entity\Property;
use App\Enum\AbsenceBehaviour;
use App\Enum\WindowBehaviour;
use App\ValueObject\ProfileSuggestion;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Die mitgelieferten Vorschläge Komfort, Eco, Nacht und Abwesend.
 *
 * Sie werden nicht bei der Einrichtung angelegt. Wer sie haben will, legt sie an; wer
 * eigene Vorstellungen hat, fängt mit einer leeren Liste an. Vier ungefragt angelegte
 * Profile stünden bei jedem herum, der sie nie wollte, und ihre Werte behaupteten
 * Behaglichkeit, die niemand geprüft hat.
 *
 * Die Werte sind Ausgangspunkte. Angelegt ist ein Vorschlag ein gewöhnliches Profil und
 * lässt sich ändern und löschen wie jedes andere.
 */
final readonly class ProfileSuggestions
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<ProfileSuggestion>
     */
    public function all(): array
    {
        return [
            new ProfileSuggestion('comfort', 21.0, WindowBehaviour::Pause, AbsenceBehaviour::Lower),
            new ProfileSuggestion('eco', 19.0, WindowBehaviour::Lower, AbsenceBehaviour::Lower),
            new ProfileSuggestion('night', 17.0, WindowBehaviour::Lower, AbsenceBehaviour::Ignore),
            new ProfileSuggestion('away', 16.0, WindowBehaviour::Lower, AbsenceBehaviour::Ignore),
        ];
    }

    public function find(string $key): ?ProfileSuggestion
    {
        foreach ($this->all() as $suggestion) {
            if ($suggestion->key === $key) {
                return $suggestion;
            }
        }

        return null;
    }

    /**
     * Macht aus einem Vorschlag ein Profil. Der Name kommt aus der Übersetzung und ist von
     * da an ein gewöhnlicher Name — wer ihn ändert, ändert ihn.
     */
    public function toProfile(ProfileSuggestion $suggestion, Property $property): HeatingProfile
    {
        $profile = new HeatingProfile($property, $this->translator->trans($suggestion->label()), $suggestion->celsius);
        $profile->setWindow($suggestion->window);
        $profile->setAbsence($suggestion->absence);

        return $profile;
    }
}
