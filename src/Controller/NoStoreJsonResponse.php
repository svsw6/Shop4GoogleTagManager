<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;

final class NoStoreJsonResponse
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function create(array $payload): JsonResponse
    {
        $response = new JsonResponse($payload);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('no-cache');
        $response->headers->addCacheControlDirective('must-revalidate');

        return $response;
    }
}
