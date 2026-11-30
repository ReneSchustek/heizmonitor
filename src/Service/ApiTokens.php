<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Enum\ApiScope;
use App\Repository\ApiTokenRepository;
use App\ValueObject\IssuedApiToken;
use Symfony\Component\Clock\ClockInterface;

/**
 * Zugriffstoken ausgeben, prüfen und widerrufen.
 *
 * Der Schlüssel entsteht hier und wird hier gehasht — sonst nirgends. Zwei Stellen, die
 * beides tun, ergeben irgendwann zwei Verfahren, und dann gilt ein Token an der einen Stelle
 * und an der anderen nicht.
 *
 * Gehasht wird mit SHA-256 und nicht mit einem Kennwortverfahren. Ein Kennwort ist kurz
 * und erraten; ein Token hat 192 Bit Zufall und ist es nicht. Ein absichtlich langsames
 * Verfahren kostete hier bei jedem einzelnen Aufruf Zeit, ohne etwas zu schützen — und eine
 * Schnittstelle, die pro Abruf hundert Millisekunden rechnet, wird umgangen.
 *
 * Verglichen wird über den Index, nicht über eine Schleife. Der Hash ist eindeutig; ein
 * Durchlauf über alle Token wäre bei jedem Aufruf eine volle Tabelle.
 */
final readonly class ApiTokens
{
    /** Damit ein gefundener Schlüssel als solcher erkennbar ist — etwa in einem Protokoll. */
    public const string PREFIX = 'hzm_';

    /** 24 Byte Zufall: mehr als genug und in hexadezimal noch handhabbar. */
    private const int BYTES = 24;

    /**
     * So viele Zeichen des Schlüssels stehen offen in der Liste.
     *
     * Gewählter Richtwert, nicht gemessen.
     */
    private const int VISIBLE = 12;

    public function __construct(
        private ApiTokenRepository $tokens,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Gibt ein Token aus. Der Schlüssel steht genau in der Rückgabe und nirgends sonst.
     *
     * @param list<ApiScope> $scopes
     */
    public function issue(string $name, array $scopes, ?\DateTimeImmutable $expiresAt = null, ?User $by = null): IssuedApiToken
    {
        $secret = self::PREFIX.bin2hex(random_bytes(self::BYTES));

        $token = new ApiToken(
            $name,
            $this->hash($secret),
            substr($secret, 0, self::VISIBLE),
            $scopes,
            $this->clock->now(),
            $by,
            $expiresAt,
        );

        $this->tokens->save($token);

        return new IssuedApiToken($token, $secret);
    }

    /**
     * Das Token zu einem vorgelegten Schlüssel — oder nichts.
     *
     * Abgelaufen und widerrufen sind hier dasselbe: kein Zugang. Der Unterschied gehört
     * in die Anzeige, nicht in die Prüfung.
     */
    public function verify(#[\SensitiveParameter] string $secret): ?ApiToken
    {
        $token = $this->tokens->findByHash($this->hash($secret));

        if (!$token instanceof ApiToken || !$token->isUsable($this->clock->now())) {
            return null;
        }

        return $token;
    }

    /**
     * Hält fest, dass das Token gerade benutzt wurde.
     *
     * Nicht bei jedem Aufruf. Ein Schreibvorgang je Abruf machte aus einer lesenden
     * Schnittstelle eine schreibende; die Auskunft „zuletzt heute" reicht, um ein
     * ungenutztes Token zu erkennen.
     */
    public function touch(ApiToken $token): void
    {
        $moment = $this->clock->now();
        $last = $token->getLastUsedAt();

        if ($last instanceof \DateTimeImmutable && $last->format('Y-m-d') === $moment->format('Y-m-d')) {
            return;
        }

        $token->markUsed($moment);
        $this->tokens->save($token);
    }

    public function revoke(ApiToken $token): void
    {
        if ($token->isRevoked()) {
            return;
        }

        $token->revoke($this->clock->now());
        $this->tokens->save($token);
    }

    /**
     * Der Hash eines Schlüssels — die einzige Form, in der er die Anwendung überdauert.
     */
    public function hash(#[\SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }
}
