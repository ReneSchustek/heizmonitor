<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Fritz;

use App\Integration\Fritz\FritzXml;
use App\Port\Exception\UnexpectedResponseException;
use PHPUnit\Framework\TestCase;

/**
 * Das Lesen einer Antwort — und was passiert, wenn sie keine ist.
 */
final class FritzXmlTest extends TestCase
{
    public function testItReadsAResponse(): void
    {
        $document = FritzXml::parse('<SessionInfo><SID>abc</SID></SessionInfo>', 'http://anlage.example');

        self::assertSame('abc', (string) $document->SID);
    }

    public function testAnUnreadableResponseIsRejected(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        FritzXml::parse('<html><body>Anmeldung', 'http://anlage.example');
    }

    public function testTheRejectionCarriesNoContentOfTheResponse(): void
    {
        // In einer Anmeldeseite steht unter Umständen mehr, als in ein Protokoll gehört.
        try {
            FritzXml::parse('<html>geheimes Zeug', 'http://anlage.example');
            self::fail('Es wurde keine Ausnahme geworfen.');
        } catch (UnexpectedResponseException $exception) {
            self::assertStringNotContainsString('geheimes Zeug', $exception->getMessage());
            self::assertStringNotContainsString('geheimes Zeug', print_r($exception->context(), true));
        }
    }
}
