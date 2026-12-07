<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Umschalten zwischen hellem und dunklem Erscheinungsbild.
 *
 * Ein Cookie und keine Sitzung: Die Wahl gilt auch dort, wo niemand angemeldet ist. Sie ist
 * keine Angabe über den Besucher, sondern eine über seinen Bildschirm.
 *
 * Ohne Cookie steht am Wurzelelement kein `data-theme`, und die Seite bleibt hell. Erst wer
 * sich entscheidet, überschreibt das.
 */
final class AppearanceController extends AbstractController
{
    /** Ein Jahr — kürzer hieße, die Wahl regelmäßig neu zu treffen. */
    private const string LIFETIME = '+1 year';

    private const string COOKIE = 'theme';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/erscheinungsbild/{theme}', name: 'appearance_switch', requirements: ['theme' => 'light|dark'], methods: ['GET'])]
    public function switch(string $theme, Request $request): Response
    {
        $response = $this->redirect($this->safeReturnTarget($request));

        $response->headers->setCookie(Cookie::create(self::COOKIE)
            ->withValue($theme)
            ->withExpires($this->clock->now()->modify(self::LIFETIME))
            ->withPath('/')
            ->withHttpOnly(true)
            ->withSecure($request->isSecure())
            ->withSameSite(Cookie::SAMESITE_LAX));

        return $response;
    }

    /**
     * Wohin nach dem Umschalten.
     *
     * Nur ein Pfad auf dieser Anwendung, nie eine vollständige Adresse: Ein `Referer` kommt
     * vom Browser und damit aus fremder Hand. Ungeprüft übernommen wäre der Umschalter eine
     * offene Weiterleitung — ein Verweis darauf schickte den Besucher woandershin, und in
     * der Adresszeile stünde bis dahin diese Anwendung.
     */
    private function safeReturnTarget(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $path = parse_url($referer, \PHP_URL_PATH);

        if (!\is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\')) {
            return $this->generateUrl('dashboard');
        }

        $query = parse_url($referer, \PHP_URL_QUERY);

        return \is_string($query) && '' !== $query ? $path.'?'.$query : $path;
    }
}
