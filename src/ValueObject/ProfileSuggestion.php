<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * Ein Vorschlag für ein Heizprofil — nicht mehr.
 *
 * Er wird erst zu einem Profil, wenn jemand ihn anlegt. Vier fest verdrahtete Profile
 * wären eine Behauptung darüber, was jemand als angenehm empfindet; angelegt ist der
 * Vorschlag ein gewöhnliches Profil und lässt sich ändern und löschen wie jedes andere.
 */
final readonly class ProfileSuggestion
{
    public function __construct(
        public string $key,
        public float $celsius,
    ) {
    }

    public function label(): string
    {
        return 'profile.suggestion.'.$this->key.'.name';
    }

    public function description(): string
    {
        return 'profile.suggestion.'.$this->key.'.text';
    }
}
