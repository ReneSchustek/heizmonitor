<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Was ein Zugriffstoken darf.
 *
 * Zwei Umfänge und keiner mehr. Lesen ist harmlos; Steuern greift in die Wohnung ein.
 * Ein einziger Umfang „alles" wäre die bequeme Wahl beim Anlegen — und danach hinge an
 * jedem Auswertungsdienst die Befugnis, die Heizung zu verstellen.
 *
 * `control` schließt Lesen ein. Eine Hausautomation, die stellt, muss vorher lesen
 * dürfen; zwei Token für einen Vorgang wären eine Hürde ohne Gewinn.
 */
enum ApiScope: string
{
    case Read = 'read';
    case Control = 'control';

    public function label(): string
    {
        return 'api.scope.'.$this->value;
    }

    /**
     * Die Rolle, die dieser Umfang trägt.
     */
    public function role(): string
    {
        return 'ROLE_API_'.strtoupper($this->value);
    }
}
