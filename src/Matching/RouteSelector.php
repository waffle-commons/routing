<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Matching;

use Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedException;
use Waffle\Commons\Contracts\Routing\MatchedRoute;

/**
 * Picks the route for an HTTP method among the routes whose path matched, in
 * priority order. The only implementation of method matching, of the 405 and of
 * its Allow set: the sequential matcher and the trie both call it.
 *
 * @internal
 */
final readonly class RouteSelector
{
    /**
     * Returns the first path-matching route that accepts the method, null when no
     * route matched the path, and raises a 405 when routes matched the path but
     * none accepts the method.
     *
     * A route with no declared methods accepts every method; the comparison is
     * case-insensitive, an empty method is GET, and per RFC 7231 §4.3.2 a route
     * that serves GET also serves HEAD.
     *
     * @param iterable<MatchedRoute> $pathMatched routes whose path matched, in priority order
     *
     * @throws MethodNotAllowedException
     */
    public static function select(string $method, iterable $pathMatched): ?MatchedRoute
    {
        $requestMethod = $method === '' ? 'GET' : strtoupper($method);

        $mismatched = [];
        foreach ($pathMatched as $route) {
            $allowed = array_map('strtoupper', $route->methods);
            if (
                $allowed === []
                || in_array($requestMethod, $allowed, true)
                || $requestMethod === 'HEAD' && in_array('GET', $allowed, true)
            ) {
                return $route;
            }

            $mismatched[] = $route;
        }

        if ($mismatched === []) {
            return null;
        }

        $allowedMethods = self::allowedMethods($mismatched);

        throw new MethodNotAllowedException($allowedMethods, sprintf(
            'The requested HTTP method %s is not allowed for this route. Allowed methods: %s.',
            $method === '' ? 'GET' : $method,
            implode(', ', $allowedMethods),
        ));
    }

    /**
     * The deterministic, RFC 7231-compliant Allow set for the routes whose path
     * matched: methods upper-cased and de-duplicated, HEAD implied by GET (§4.3.2),
     * OPTIONS always advertised (the pipeline auto-answers it), sorted so the
     * response and its `Allow` header are stable across requests.
     *
     * @param list<MatchedRoute> $pathMatched
     * @return list<string>
     */
    private static function allowedMethods(array $pathMatched): array
    {
        $methods = [];
        foreach ($pathMatched as $route) {
            foreach ($route->methods as $httpMethod) {
                $methods[] = strtoupper($httpMethod);
            }
        }

        if (in_array('GET', $methods, true)) {
            $methods[] = 'HEAD';
        }
        $methods[] = 'OPTIONS';

        $methods = array_values(array_unique($methods));
        sort($methods);

        return $methods;
    }
}
