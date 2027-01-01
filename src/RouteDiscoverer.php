<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use Waffle\Commons\Contracts\Container\ContainerInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\DuplicateRouteException;
use Waffle\Commons\Routing\Exception\MissingClassRouteException;

final readonly class RouteDiscoverer
{
    private RouteParser $parser;

    public function __construct(
        private string|false $directory,
    ) {
        $this->parser = new RouteParser();
    }

    /**
     * Scans the directory and parses every controller it holds. The scan runs
     * here, not in the constructor, so a router whose routes come from the cache
     * never walks the tree.
     *
     * @param ContainerInterface $_container not used; the parameter is deprecated
     *                                       since 0.1.0-beta8, removed in 1.0.0-RC1
     *
     * @return list<MatchedRoute>
     *
     * @throws DuplicateRouteException    when two controllers declare the same path and an overlapping method
     * @throws MissingClassRouteException when a method declares a route and its class does not
     */
    public function discover(ContainerInterface $_container): array
    {
        $files = new ControllerFinder()->find(directory: $this->directory);
        if ($files === false) {
            return [];
        }

        $routes = [];
        foreach ($files as $file) {
            foreach ($this->parser->parse($file) as $route) {
                $this->parser->assertUnique($route, $routes);
                $routes[] = $route;
            }
        }

        return $routes;
    }
}
