<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Integration\Fritz\FritzChallenge;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\TestCase;

/**
 * Die Antwort auf die Anmeldeaufforderung — beide Verfahren und die Fälle, in denen die
 * Aufforderung nicht stimmt.
 */
final class FritzChallengeTest extends TestCase
{
    private const string PBKDF2 = '2$100$aabb$200$ccdd';

    public function testItAnswersTheNewerChallengeWithTheSecondSalt(): void
    {
        $answer = FritzChallenge::answer(self::PBKDF2, 'geheim');

        [$salt, $hash] = explode('$', $answer);

        self::assertSame('ccdd', $salt);
        self::assertSame(64, \strlen($hash), 'Ein SHA-256 in Hexadezimalschreibweise hat 64 Zeichen.');
    }

    public function testTheAnswerIsReproducibleAndDependsOnThePassword(): void
    {
        $first = FritzChallenge::answer(self::PBKDF2, 'geheim');

        self::assertSame($first, FritzChallenge::answer(self::PBKDF2, 'geheim'));
        self::assertNotSame($first, FritzChallenge::answer(self::PBKDF2, 'geheim2'));
    }

    public function testTheAnswerContainsNoTraceOfThePassword(): void
    {
        // Die Antwort wird über das Netz geschickt. Stünde das Kennwort darin, wäre die
        // ganze Rechnerei umsonst.
        self::assertStringNotContainsString('geheim', FritzChallenge::answer(self::PBKDF2, 'geheim'));
        self::assertStringNotContainsString('geheim', FritzChallenge::answer('1a2b3c4d', 'geheim'));
    }

    public function testItAnswersTheOlderChallengeOverTheSixteenBitEncoding(): void
    {
        $expected = '1a2b3c4d-'.md5(mb_convert_encoding('1a2b3c4d-geheim', 'UTF-16LE', 'UTF-8'));

        self::assertSame($expected, FritzChallenge::answer('1a2b3c4d', 'geheim'));
    }

    public function testAnIncompleteChallengeIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        FritzChallenge::answer('2$100$aabb', 'geheim');
    }

    public function testAChallengeWithoutRoundsIsRejected(): void
    {
        // Null Runden hieße: das Kennwort ohne Rechnung. Das wäre keine Anmeldung, sondern
        // eine Übertragung im Klartext.
        $this->expectException(UnexpectedResponseException::class);

        FritzChallenge::answer('2$0$aabb$200$ccdd', 'geheim');
    }

    public function testAChallengeWithAnUnreadableSaltIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        FritzChallenge::answer('2$100$xyz$200$ccdd', 'geheim');
    }
}
