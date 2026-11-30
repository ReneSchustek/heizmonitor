<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\BackupScope;
use App\Enum\ExportFormat;
use App\Enum\ExportState;
use App\Enum\ExportSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Die Festlegungen hinter Ausgabe und Sicherung.
 *
 * Der Druck ist das Format ohne Datei. Alles andere entsteht als Datei und wird
 * heruntergeladen; ein PDF entsteht im Druckdialog des Browsers und trägt darum die Endung
 * einer Seite.
 *
 * Nicht jeder Gegenstand kennt Räume. Kosten hängen an der Abrechnung des ganzen
 * Objekts; ein Filter nach Raum wäre dort eine Zusage, die keine Zeile einlösen kann.
 */
#[CoversClass(ExportSubject::class)]
#[CoversClass(ExportFormat::class)]
#[CoversClass(ExportState::class)]
#[CoversClass(BackupScope::class)]
final class ExportAndBackupEnumTest extends TestCase
{
    public function testEverySubjectNamesItsOwnTranslation(): void
    {
        foreach (ExportSubject::cases() as $subject) {
            self::assertSame('export.subject.'.$subject->value, $subject->label());
        }
    }

    public function testCostsKnowNoRoomsButAPeriod(): void
    {
        // Eine Abrechnung gilt dem Objekt, nicht dem Wohnzimmer.
        self::assertFalse(ExportSubject::Costs->knowsRooms());
        self::assertTrue(ExportSubject::Costs->knowsPeriods());
    }

    public function testMeasurementsKnowRoomsButNoPeriod(): void
    {
        self::assertTrue(ExportSubject::Measurements->knowsRooms());
        self::assertFalse(ExportSubject::Measurements->knowsPeriods());
    }

    public function testReadingsHangOnAPeriod(): void
    {
        self::assertTrue(ExportSubject::Readings->knowsPeriods());
    }

    public function testTheFormatsCarryEndingAndMediaType(): void
    {
        self::assertSame('csv', ExportFormat::Csv->extension());
        self::assertSame('text/csv; charset=UTF-8', ExportFormat::Csv->mediaType());
        self::assertSame('application/json', ExportFormat::Json->mediaType());
        self::assertStringContainsString('spreadsheetml', ExportFormat::Xlsx->mediaType());
        self::assertSame('export.format.csv', ExportFormat::Csv->label());
    }

    public function testThePrintIsNoFileAndCarriesTheEndingOfAPage(): void
    {
        self::assertSame('html', ExportFormat::Pdf->extension());
        self::assertFalse(ExportFormat::Pdf->isFile());
        self::assertStringContainsString('text/html', ExportFormat::Pdf->mediaType());

        foreach ([ExportFormat::Csv, ExportFormat::Json, ExportFormat::Xlsx] as $format) {
            self::assertTrue($format->isFile());
        }
    }

    public function testTheStateShowsItsToneAndOnlyOneIsReady(): void
    {
        self::assertSame('neutral', ExportState::Pending->tone());
        self::assertSame('neutral', ExportState::Running->tone());
        self::assertSame('ok', ExportState::Ready->tone());
        self::assertSame('error', ExportState::Failed->tone());

        self::assertTrue(ExportState::Ready->isReady());
        self::assertFalse(ExportState::Failed->isReady());
        self::assertSame('export.state.ready', ExportState::Ready->label());
    }

    public function testOnlyTheSmallScopeLeavesRowsBehind(): void
    {
        // Die Tabelle bleibt im Abzug, ihre Zeilen nicht.
        self::assertSame(['public.app_measurement'], BackupScope::WithoutMeasurements->withoutData());
        self::assertSame([], BackupScope::Full->withoutData());
        self::assertSame('backup.scope.voll', BackupScope::Full->label());
    }
}
