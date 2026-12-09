<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use Waffle\Commons\Contracts\Routing\MatchedRoute;

/**
 * The cached route table as plain arrays, so it survives any PSR-16 adapter: one
 * that serialises PHP objects and one that stores JSON (which gives arrays back).
 *
 * @internal
 */
final readonly class RouteTableCodec
{
    /**
     * @param list<MatchedRoute> $routes
     * @return list<array{className: string, method: string, arguments: array<string, string>, path: string, name: string, priority: int, methods: list<string>}>
     */
    public static function encode(array $routes): array
    {
        $entries = [];
        foreach ($routes as $route) {
            $entries[] = [
                'className' => $route->className,
                'method' => $route->method,
                'arguments' => self::scalarArguments($route->arguments),
                'path' => $route->path,
                'name' => $route->name,
                'priority' => $route->priority,
                'methods' => array_values($route->methods),
            ];
        }

        return $entries;
    }

    /**
     * Rebuilds the route table from a cache read: {@see MatchedRoute} instances
     * pass as they are, encoded entries are rebuilt. Any entry that is neither
     * rejects the whole table (null), so the router re-discovers from source.
     *
     * @return list<MatchedRoute>|null
     */
    public static function decode(array $candidate): ?array
    {
        $routes = [];
        foreach ($candidate as $entry) {
            $route = $entry instanceof MatchedRoute ? $entry : null;
            if ($route === null && is_array($entry)) {
                $route = self::entry($entry);
            }

            if ($route === null) {
                return null;
            }

            $routes[] = $route;
        }

        return $routes;
    }

    private static function entry(array $entry): ?MatchedRoute
    {
        $className = $entry['className'] ?? null;
        $method = $entry['method'] ?? null;
        $arguments = $entry['arguments'] ?? null;
        $path = $entry['path'] ?? null;
        $name = $entry['name'] ?? null;
        $priority = $entry['priority'] ?? 0;
        $methods = self::methods($entry);

        if (
            !is_string($className)
            || !class_exists($className)
            || !is_string($method)
            || $method === ''
            || !is_string($path)
            || !$path
            || !is_string($name)
            || !$name
            || !is_array($arguments)
            || !is_int($priority)
            || $methods === null
        ) {
            return null;
        }

        // A cached argument that is not a name-to-type string pair: refuse the entry, so the router discovers its
        // routes again instead of handing MatchedRoute a wider table (D-137).
        $strings = self::scalarArguments($arguments);
        if (count($strings) !== count($arguments)) {
            return null;
        }

        return new MatchedRoute(
            className: $className,
            method: $method,
            arguments: $strings,
            path: $path,
            name: $name,
            priority: $priority,
            methods: $methods,
        );
    }

    /**
     * The entry's HTTP methods (none means all), or null when they are not a list of strings.
     *
     * @return list<string>|null
     */
    private static function methods(array $entry): ?array
    {
        $methods = $entry['methods'] ?? [];
        if (!is_array($methods)) {
            return null;
        }

        $list = [];
        foreach ($methods as $method) {
            if (!is_string($method)) {
                return null;
            }

            $list[] = $method;
        }

        return $list;
    }

    /**
     * The discovery-time argument table maps a parameter name to its type name (D-137): any other entry is
     * dropped, so the cached table holds strings only.
     *
     * @return array<string, string>
     */
    private static function scalarArguments(array $arguments): array
    {
        $strings = [];
        foreach ($arguments as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }

            $strings[$key] = $value;
        }

        return $strings;
    }
}
