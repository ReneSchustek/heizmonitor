<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\ApiToken;
use App\Enum\ApiScope;
use App\Service\ApiTokens;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Ausgabe, Prüfung und Widerruf der Zugriffstoken.
 *
 * Der Schlüssel überdauert die Anwendung nur als Hash. Wer die Datenbank liest, bekommt
 * damit keinen Zugang — das ist die Zusage, die hier geprüft wird.
 *
 * Abgelaufen und widerrufen sind für die Prüfung dasselbe: kein Zugang. Der Unterschied
 * gehört in die Anzeige, nicht in die Entscheidung.
 */
final class ApiTokensTest extends KernelTestCase
{
    use CreatesUsers;

    public function testAnIssuedTokenIsStoredOnlyAsAHash(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        self::assertStringStartsWith(ApiTokens::PREFIX, $issued->secret);
        self::assertNotSame($issued->secret, $issued->token->getTokenHash());
        self::assertSame($this->tokens()->hash($issued->secret), $issued->token->getTokenHash());
        self::assertSame($issued->token->getPrefix(), substr($issued->secret, 0, \strlen($issued->token->getPrefix())));
    }

    public function testTwoTokensNeverShareTheirSecret(): void
    {
        self::bootKernel();

        $first = $this->tokens()->issue('Erstes', [ApiScope::Read]);
        $second = $this->tokens()->issue('Zweites', [ApiScope::Read]);

        self::assertNotSame($first->secret, $second->secret);
    }

    public function testAValidTokenIsFoundByItsSecret(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        $found = $this->tokens()->verify($issued->secret);

        self::assertInstanceOf(ApiToken::class, $found);
        self::assertSame($issued->token->getId(), $found->getId());
        self::assertTrue($found->allows(ApiScope::Read));
        self::assertFalse($found->allows(ApiScope::Control));
    }

    public function testAnUnknownSecretFindsNothing(): void
    {
        self::bootKernel();

        self::assertNull($this->tokens()->verify('hzm_gibtsnicht'));
    }

    public function testARevokedTokenIsNoLongerValid(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        $this->tokens()->revoke($issued->token);

        self::assertNull($this->tokens()->verify($issued->secret));
        self::assertTrue($issued->token->isRevoked());
    }

    public function testRevokingTwiceKeepsTheFirstMoment(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        $this->tokens()->revoke($issued->token);
        $first = $issued->token->getRevokedAt();
        $this->tokens()->revoke($issued->token);

        self::assertSame($first, $issued->token->getRevokedAt());
    }

    public function testAnExpiredTokenIsNoLongerValid(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Alt', [ApiScope::Read], new \DateTimeImmutable('2020-01-01 00:00:00'));

        self::assertNull($this->tokens()->verify($issued->secret));
        self::assertTrue($issued->token->isExpired($this->now()));
    }

    public function testATokenWithoutAnExpiryStaysValid(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Dauerhaft', [ApiScope::Read]);

        self::assertFalse($issued->token->isExpired($this->now()));
        self::assertTrue($issued->token->isUsable($this->now()));
    }

    public function testTheUseIsRecordedOncePerDayAndNotPerCall(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        $this->tokens()->touch($issued->token);
        $first = $issued->token->getLastUsedAt();
        $this->tokens()->touch($issued->token);

        // Ein Schreibvorgang je Abruf machte aus einer lesenden Schnittstelle eine
        // schreibende.
        self::assertNotNull($first);
        self::assertSame($first, $issued->token->getLastUsedAt());
    }

    public function testAControlTokenCarriesBothRoles(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Hausautomation', [ApiScope::Control]);

        self::assertContains('ROLE_API', $issued->token->getRoles());
        self::assertContains('ROLE_API_CONTROL', $issued->token->getRoles());
        // Die Kennung nennt niemals den Schlüssel — sie steht in jeder Protokollzeile.
        self::assertStringNotContainsString($issued->secret, $issued->token->getUserIdentifier());
    }

    public function testTheIssuerIsRemembered(): void
    {
        self::bootKernel();
        $user = $this->createUser('ausgeber@example.org');

        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read], null, $user);

        self::assertSame($user->getId(), $issued->token->getCreatedBy()?->getId());
    }

    public function testAnUnknownScopeInTheDatabaseIsIgnored(): void
    {
        self::bootKernel();
        $issued = $this->tokens()->issue('Grafana', [ApiScope::Read]);

        // Ein Umfang, den `ApiScope` nicht mehr kennt, fällt weg, statt den Zugang unbrauchbar zu
        // machen. Nur über die Eigenschaft: Der Setter nähme so einen Wert gar nicht an.
        (new \ReflectionProperty(ApiToken::class, 'scopes'))->setValue($issued->token, ['read', 'gone']);

        self::assertSame([ApiScope::Read], $issued->token->getScopes());
    }

    private function tokens(): ApiTokens
    {
        return $this->service(ApiTokens::class);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->service(ClockInterface::class)->now();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = static::getContainer()->get($id);

        if (!$service instanceof $id) {
            throw new \LogicException(\sprintf('Dienst "%s" fehlt im Testcontainer.', $id));
        }

        return $service;
    }
}
