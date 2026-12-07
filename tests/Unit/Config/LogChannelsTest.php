<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Jeder Protokollkanal der Anwendung braucht in Produktion einen Handler, der auch Meldungen
 * ohne Fehler schreibt. Sonst bleiben sie im Puffer des Haupthandlers und werden verworfen.
 */
final class LogChannelsTest extends TestCase
{
    public function testEveryChannelOfTheApplicationReachesAFile(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/config/packages/monolog.yaml');
        $handlers = $config['when@prod']['monolog']['handlers'];
        $written = [];

        foreach ($handlers as $handler) {
            if ('rotating_file' === $handler['type'] && 'info' === ($handler['level'] ?? null)) {
                $written = [...$written, ...($handler['channels'] ?? [])];
            }
        }

        $declared = $this->declaredChannels();

        self::assertNotSame([], $declared);
        self::assertSame([], array_values(array_diff($declared, $written)));
        // Sonst stünde dieselbe Meldung zweimal da.
        self::assertSame([], array_values(array_diff(
            array_map(static fn (string $channel): string => '!'.$channel, $declared),
            $handlers['main']['channels'],
        )));
    }

    public function testRequestAddressesStayOutOfTheProductionLog(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3).'/config/packages/monolog.yaml');

        self::assertContains('!http_client', $config['when@prod']['monolog']['handlers']['main']['channels']);
    }

    /**
     * @return list<string>
     */
    private function declaredChannels(): array
    {
        $channels = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3).'/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);

            if (1 === preg_match("/#\[WithMonologChannel\('([a-z_]+)'\)\]/", (string) file_get_contents($file->getPathname()), $match)) {
                $channels[$match[1]] = $match[1];
            }
        }

        return array_values($channels);
    }
}
