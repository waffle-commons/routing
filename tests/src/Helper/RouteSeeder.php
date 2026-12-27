<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper;

use ReflectionProperty;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Router;

/**
 * Gives a router its routes without a boot, so a test runs the sequential matcher on a table of its own.
 * `Router::$routes` is read-only from outside: only a test writes it, and by reflection.
 */
final readonly class RouteSeeder
{
    /** @param list<MatchedRoute> $routes */
    public static function seed(Router $router, array $routes): Router
    {
        new ReflectionProperty(Router::class, 'routes')->setValue($router, $routes);

        return $router;
    }
}
