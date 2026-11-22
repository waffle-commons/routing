<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use Waffle\Commons\Contracts\Container\ContainerInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\DuplicateRouteException;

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
     * never walks the tree. The container is not used.
     *
     * @return list<MatchedRoute>
     *
     * @throws DuplicateRouteException when two controllers declare the same path and an overlapping method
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
