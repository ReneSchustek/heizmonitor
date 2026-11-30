<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Property;
use App\Enum\AbsenceBehaviour;
use App\Enum\WindowBehaviour;
use App\Service\ProfileSuggestions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Die mitgelieferten Vorschläge.
 *
 * Sie sind Vorschläge und keine Profile. Geprüft wird deshalb vor allem, dass aus einem
 * Vorschlag ein gewöhnliches Profil wird — eines, das sich ändern und löschen lässt.
 */
#[CoversClass(ProfileSuggestions::class)]
final class ProfileSuggestionsTest extends TestCase
{
    public function testFourSuggestionsAreOffered(): void
    {
        $keys = array_map(static fn ($suggestion): string => $suggestion->key, $this->suggestions()->all());

        self::assertSame(['comfort', 'eco', 'night', 'away'], $keys);
    }

    public function testEachSuggestionCarriesItsOwnTranslationKeys(): void
    {
        $comfort = $this->suggestions()->find('comfort');

        self::assertNotNull($comfort);
        self::assertSame('profile.suggestion.comfort.name', $comfort->label());
        self::assertSame('profile.suggestion.comfort.text', $comfort->description());
    }

    public function testAnUnknownKeyIsNotInvented(): void
    {
        self::assertNull($this->suggestions()->find('tropisch'));
    }

    public function testASuggestionBecomesAnOrdinaryProfile(): void
    {
        $suggestion = $this->suggestions()->find('night');
        self::assertNotNull($suggestion);

        $profile = $this->suggestions()->toProfile($suggestion, $this->property());

        self::assertSame(17.0, $profile->getCelsius());
        self::assertSame(WindowBehaviour::Lower, $profile->getWindow());
        self::assertSame(AbsenceBehaviour::Ignore, $profile->getAbsence());

        // Von hier an ein gewöhnlicher Name: Wer ihn ändert, ändert ihn.
        $profile->setName('Schlafen');
        self::assertSame('Schlafen', $profile->getName());
    }

    private function suggestions(): ProfileSuggestions
    {
        return new ProfileSuggestions(new IdentityTranslator());
    }

    private function property(): Property
    {
        return new Property('Haus', 'Europe/Berlin', 'EUR', new \DateTimeImmutable('2026-01-01'));
    }
}
