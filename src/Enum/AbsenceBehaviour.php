<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was bei Abwesenheit geschehen soll.
 *
 * Abwesenheit erkennt die Anwendung nicht selbst; die Einstellung steht am Profil, damit
 * Urlaubsbetrieb und Automationen eine gemeinsame Heimat dafür haben. Sie behauptet nichts
 * über den Aufenthalt eines Menschen, sondern sagt, was gelten soll, wenn die Anwendung
 * Abwesenheit annimmt.
 */
enum AbsenceBehaviour: string
{
    case Ignore = 'ignore';
    case Lower = 'lower';

    public function label(): string
    {
        return 'profile.absence.'.$this->value;
    }
}
