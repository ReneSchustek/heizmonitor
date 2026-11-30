<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\ValueObject\ApiFilter;
use App\ValueObject\ApiPage;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Der immer gleiche Weg von der Anfrage zur Seite.
 *
 * Er steht hier und nicht in jeder Aktion: Ein Endpunkt, der die Obergrenze anders
 * liest als die übrigen, fällt niemandem auf, bis Werte fehlen.
 */
trait ServesPages
{
    private function filterOf(Request $request): ApiFilter
    {
        return ApiFilter::fromQuery($request->query->all());
    }

    private function page(ApiPage $page): JsonResponse
    {
        return new JsonResponse($page->toArray());
    }
}
