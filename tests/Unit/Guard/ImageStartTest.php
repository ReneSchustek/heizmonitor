<?php

declare(strict_types=1);

namespace App\Tests\Unit\Guard;

use PHPUnit\Framework\TestCase;

/**
 * Der Start des ausgelieferten Abbilds übersteht eine Aktualisierung.
 *
 * Der Zwischenspeicher liegt im Datenträger und überlebt den Neubau. Eine frische Anlage
 * zeigt davon nichts, erst die nächste Fassung trifft auf den Stand der vorigen.
 */
final class ImageStartTest extends TestCase
{
    public function testTheCacheOfThePreviousVersionIsRemovedBeforeTheFirstCommand(): void
    {
        $script = (string) file_get_contents(\dirname(__DIR__, 3).'/docker/app-entrypoint.sh');

        $removal = strpos($script, 'rm -rf "var/cache/${APP_ENV:-prod}"');
        $firstCommand = strpos($script, 'php bin/console');

        self::assertNotFalse($removal, 'Das Startskript entfernt den alten Zwischenspeicher nicht.');
        self::assertNotFalse($firstCommand);
        self::assertLessThan($firstCommand, $removal, 'Schon der erste Befehl lädt den alten Zwischenspeicher.');
    }
}
