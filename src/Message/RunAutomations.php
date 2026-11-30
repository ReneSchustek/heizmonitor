<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Der Auftrag, die Automationen auszuwerten.
 *
 * Minütlich. Ein Zeitauslöser steht auf die Minute genau; ein langsamerer Takt ließe ihn
 * um Viertelstunden wandern, und „um 6 Uhr" hieße dann irgendwann zwischen 6 und 6:15.
 */
final readonly class RunAutomations
{
}
