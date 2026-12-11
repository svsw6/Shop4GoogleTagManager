<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shopware\Core\PlatformRequest;
use Shopware\Storefront\Framework\Routing\StorefrontRouteScope;
use Symfony\Component\HttpFoundation\Request;

final class StorefrontRequest
{
    public static function isStorefront(Request $request): bool
    {
        $scopes = $request->attributes->get(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, []);

        return \is_array($scopes) && \in_array(StorefrontRouteScope::ID, $scopes, true);
    }

    public static function isCacheable(Request $request): bool
    {
        $cache = $request->attributes->get(PlatformRequest::ATTRIBUTE_HTTP_CACHE);

        return $cache !== null && $cache !== false;
    }

    public static function route(Request $request): string
    {
        return (string) $request->attributes->get('_route', '');
    }
}
