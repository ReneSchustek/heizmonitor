<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BillingPeriod;
use App\Entity\Property;
use App\Entity\PropertyBilling;
use App\Entity\Unit;
use App\ValueObject\Money;
use App\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;

/**
 * Die Objektanalyse führt keine personenbezogenen Daten Dritter.
 *
 * Aus einer Hausabrechnung werden ausschließlich Summen übernommen: keine Namen, keine
 * Wohnungsnummern, keine Einzelverbräuche fremder Parteien. Das gilt auch dann, wenn sie
 * im Dokument stehen.
 *
 * Eine Regel, die niemand prüft, hält nicht. Diese Prüfung sieht in das Datenmodell und
 * schlägt fehl, sobald jemand ein Feld ergänzt, in das so etwas passte. Sie ist streng:
 * Auch ein Freitextfeld für „Bemerkung" wäre die Stelle, an der die Namen doch landen.
 */
final class PropertyBillingPrivacyTest extends TestCase
{
    /**
     * Die Felder, die es geben darf — und kein einziges mehr.
     */
    private const array ALLOWED = ['id', 'period', 'heatingCosts', 'waterCosts', 'totalUnits'];

    /**
     * Begriffe, die auf eine Person, eine Wohnung oder einen Einzelverbrauch deuten.
     */
    private const string FORBIDDEN = 'name|tenant|mieter|resident|bewohner|person|address|anschrift|apartment|wohnung'
        .'|unit_number|party|partei|note|bemerkung|comment|kommentar|contact|kontakt|email|phone|telefon';

    public function testTheModelHasNoFieldBeyondTheSums(): void
    {
        $fields = array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            (new \ReflectionClass(PropertyBilling::class))->getProperties(),
        );

        sort($fields);
        $allowed = self::ALLOWED;
        sort($allowed);

        self::assertSame($allowed, $fields);
    }

    public function testNoFieldNameSuggestsAPersonAnApartmentOrASingleConsumption(): void
    {
        foreach ((new \ReflectionClass(PropertyBilling::class))->getProperties() as $property) {
            self::assertSame(
                0,
                preg_match('/'.self::FORBIDDEN.'/i', $property->getName()),
                \sprintf('Das Feld "%s" deutet auf personenbezogene Daten Dritter.', $property->getName()),
            );
        }
    }

    public function testTheGuardWouldNoticeAForbiddenField(): void
    {
        // Ohne diesen Test wäre die Prüfung oben eine grüne Zeile, die auch dann grün
        // bliebe, wenn sie gar nichts mehr sucht.
        foreach (['tenantName', 'apartmentNumber', 'note'] as $name) {
            self::assertSame(1, preg_match('/'.self::FORBIDDEN.'/i', $name));
        }
    }

    public function testTheSumsAreReadableAndTheTotalIsTheirSum(): void
    {
        $totals = new PropertyBilling(
            $this->period(),
            Money::of('4200.00', 'EUR'),
            Money::of('800.00', 'EUR'),
            Quantity::of('12500'),
        );

        self::assertSame('4200.00', $totals->getHeatingCosts()->amount);
        self::assertSame('800.00', $totals->getWaterCosts()->amount);
        self::assertSame('5000.00', $totals->getTotalCosts()->amount);
        self::assertSame('12500.000', $totals->getTotalUnits()->amount);
        self::assertNull($totals->getId());
    }

    private function period(): BillingPeriod
    {
        return new BillingPeriod(
            new Unit(
                new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-09-04')),
                'Wohnung',
            ),
            'Abrechnung 2024/2025',
            new \DateTimeImmutable('2024-12-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
    }
}
