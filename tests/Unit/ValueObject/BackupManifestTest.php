<?php

declare(strict_types=1);

namespace App\Tests\Unit\ValueObject;

use App\Enum\ExportFormat;
use App\Enum\ExportSubject;
use App\ValueObject\BackupManifest;
use App\ValueObject\ExportRequest;
use App\ValueObject\RestorePreview;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Beschreibung einer Sicherung und der Auftrag einer Ausgabe.
 *
 * Eine unlesbare Beschreibung darf nicht in eine Ausnahme laufen. Sie kommt aus einer
 * Datei, die jemand angefasst haben kann; sie ist Eingabe und kein Programmzustand. Was
 * nicht passt, wird leer — und genau daran scheitert die Sicherung dann in der Prüfung,
 * sichtbar und mit Begründung.
 *
 * Der Schemastand ist die jüngste Wanderung, nicht die Fassungsnummer. Nur er sagt, ob
 * ein Abzug in dieses Schema passt.
 */
#[CoversClass(BackupManifest::class)]
#[CoversClass(ExportRequest::class)]
#[CoversClass(RestorePreview::class)]
final class BackupManifestTest extends TestCase
{
    public function testTheSchemaIsTheYoungestMigration(): void
    {
        $manifest = $this->manifest(['migrations' => ['Version20260101000000', 'Version20260901000000']]);

        self::assertSame('Version20260901000000', $manifest->schema());
    }

    public function testAManifestWithoutMigrationsHasNoSchema(): void
    {
        self::assertSame('', $this->manifest(['migrations' => []])->schema());
    }

    public function testItSurvivesTheJourneyThroughItsOwnForm(): void
    {
        $manifest = $this->manifest([]);
        $again = BackupManifest::fromArray($manifest->toArray());

        self::assertSame($manifest->scope, $again->scope);
        self::assertSame($manifest->counts, $again->counts);
        self::assertSame($manifest->checksums, $again->checksums);
        self::assertSame($manifest->createdAt->format(\DATE_ATOM), $again->createdAt->format(\DATE_ATOM));
    }

    public function testWhatIsNoListBecomesAnEmptyList(): void
    {
        $manifest = BackupManifest::fromArray([
            'createdAt' => 'kein Zeitpunkt',
            'migrations' => 'keine Liste',
            'counts' => 17,
            'checksums' => false,
        ]);

        self::assertSame([], $manifest->migrations);
        self::assertSame([], $manifest->counts);
        self::assertSame([], $manifest->checksums);
        // Ein unlesbarer Zeitpunkt wird zum Anfang der Zeitrechnung, nicht zu einer Ausnahme.
        self::assertSame('1970', $manifest->createdAt->format('Y'));
        self::assertSame(BackupManifest::SECRET_NOTE, $manifest->note);
    }

    public function testTheValuesAreForcedIntoTheirType(): void
    {
        $manifest = BackupManifest::fromArray([
            'migrations' => [123],
            'counts' => ['app_room' => '4'],
            'checksums' => ['datenbank.sql' => 99],
            'documents' => '2',
        ]);

        self::assertSame(['123'], $manifest->migrations);
        self::assertSame(['app_room' => 4], $manifest->counts);
        self::assertSame(['datenbank.sql' => '99'], $manifest->checksums);
        self::assertSame(2, $manifest->documents);
    }

    public function testAPreviewWithoutAManifestShowsNoRows(): void
    {
        // Eine abgelehnte Sicherung hat keine Beschreibung — und damit nichts zu zeigen.
        $preview = RestorePreview::refused('restore.refused.unreadable');

        self::assertFalse($preview->isPossible());
        self::assertSame([], $preview->rows());
    }

    public function testTheRequestKeepsItsPeriodThroughItsStoredForm(): void
    {
        $request = new ExportRequest(
            ExportSubject::Statistics,
            ExportFormat::Json,
            7,
            new \DateTimeImmutable('2026-01-01 00:00:00+01:00'),
            new \DateTimeImmutable('2026-02-01 00:00:00+01:00'),
            room: 3,
        );

        $again = ExportRequest::fromArray($request->toArray());

        self::assertSame('2026-01-01T00:00:00+01:00', $again->from?->format(\DATE_ATOM));
        self::assertSame('2026-02-01T00:00:00+01:00', $again->until?->format(\DATE_ATOM));
        self::assertSame(3, $again->room);
        self::assertNull($again->device);
    }

    public function testAnUnreadableRequestFallsBackInsteadOfFailing(): void
    {
        $request = ExportRequest::fromArray([
            'from' => 'irgendwann',
            'until' => '',
            'room' => '0',
            'device' => 'keine Zahl',
        ]);

        self::assertNull($request->from);
        self::assertNull($request->until);
        self::assertNull($request->room);
        self::assertNull($request->device);
        self::assertSame(ExportSubject::Measurements, $request->subject);
        self::assertSame(ExportFormat::Csv, $request->format);
    }

    public function testTheFileNameNamesSubjectAndMoment(): void
    {
        $request = new ExportRequest(ExportSubject::Costs, ExportFormat::Xlsx, 1);

        self::assertSame(
            'kosten-2026-03-04-101500.xlsx',
            $request->fileName(new \DateTimeImmutable('2026-03-04 10:15:00')),
        );
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function manifest(array $changes): BackupManifest
    {
        return BackupManifest::fromArray([
            'createdAt' => '2026-09-04T12:00:00+02:00',
            'scope' => 'voll',
            'version' => '0.1.0',
            'migrations' => ['Version20260101000000'],
            'counts' => ['app_room' => 4],
            'checksums' => ['datenbank.sql' => 'abc'],
            'documents' => 1,
            ...$changes,
        ]);
    }
}
