<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\ValueObject\BackupManifest;
use App\ValueObject\RestorePreview;
use PHPUnit\Framework\TestCase;

/**
 * Die Vorschau nennt, was beim Einspielen verloren ginge.
 *
 * Eine Sicherung ohne Messwerte leert die Messreihe. In einer langen Liste von Zahlen wird
 * das überlesen — deshalb steht es zusätzlich als eigene Auskunft da.
 */
final class RestorePreviewTest extends TestCase
{
    public function testATableWithFewerRowsAfterwardsIsNamed(): void
    {
        $preview = RestorePreview::of(
            $this->manifest(['app_measurement' => 0, 'app_room' => 4]),
            ['app_measurement' => 12_000, 'app_room' => 4],
        );

        self::assertSame(['app_measurement'], $preview->losses());
    }

    public function testAnOlderButCompleteBackupWithMoreRowsLosesNothing(): void
    {
        $preview = RestorePreview::of($this->manifest(['app_room' => 6]), ['app_room' => 4]);

        self::assertSame([], $preview->losses());
    }

    public function testARefusedBackupNamesNoLosses(): void
    {
        self::assertSame([], RestorePreview::refused('restore.refused.checksum')->losses());
    }

    /**
     * @param array<string, int> $counts
     */
    private function manifest(array $counts): BackupManifest
    {
        return new BackupManifest(new \DateTimeImmutable('2026-09-01T12:00:00+00:00'), 'ohne-messwerte', '0.1.0', [], $counts, [], 0);
    }
}
