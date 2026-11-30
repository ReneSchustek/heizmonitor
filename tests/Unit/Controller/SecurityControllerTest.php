<?php

declare(strict_types=1);

namespace App\Tests\Unit\Controller;

use App\Controller\SecurityController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Abmelderoute gehört der Firewall.
 *
 * Die Controllermethode gibt der Route nur ihren Namen und darf nie selbst laufen.
 */
#[CoversClass(SecurityController::class)]
final class SecurityControllerTest extends TestCase
{
    public function testTheLogoutMethodIsNeverReachedByItself(): void
    {
        // Die Firewall fängt den Aufruf ab, bevor der Controller drankommt. Die Methode
        // existiert nur, damit die Route einen Namen hat — und sagt das deutlich, falls
        // jemand die Firewall-Einstellung entfernt.
        $this->expectException(\LogicException::class);

        (new SecurityController())->logout();
    }
}
