<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Waffle\Commons\Contracts\Routing\Attribute\Route;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\DuplicateRouteException;
use Waffle\Commons\Routing\Exception\MissingClassRouteException;

final readonly class RouteParser
{
    /**
     * @param class-string $controllerClass
     * @return list<MatchedRoute>
     *
     * @throws DuplicateRouteException    when two methods declare the same path and an overlapping method
     * @throws MissingClassRouteException when a method declares a route and the class does not
     */
    public function parse(string $controllerClass): array
    {
        if (!class_exists($controllerClass)) {
            return [];
        }

        // 1. Analyze class via Reflection FIRST to avoid unnecessary/unsafe instantiation.
        $reflection = new ReflectionClass($controllerClass);

        // Ignore abstracts and interfaces
        if ($reflection->isAbstract() || $reflection->isInterface()) {
            return [];
        }

        // A class without #[Route] is not a controller, unless one of its methods says otherwise.
        $attributes = $reflection->getAttributes(Route::class);
        if ($attributes === []) {
            self::assertNoLostRoute($reflection);

            return [];
        }

        // 2. Instantiate the Route attribute directly from reflection
        $classRoute = $attributes[0]->newInstance();

        $routes = [];
        foreach ($reflection->getMethods() as $method) {
            $newRoute = $this->createRoute($controllerClass, $classRoute, $method, $routes);
            if ($newRoute !== null) {
                $routes[] = $newRoute;
            }
        }

        return $routes;
    }

    /**
     * Refuses a class without `#[Route]` when one of its methods carries it.
     *
     * @template T of object
     * @param ReflectionClass<T> $controller
     *
     * @throws MissingClassRouteException
     */
    private static function assertNoLostRoute(ReflectionClass $controller): void
    {
        $lost = array_find(
            $controller->getMethods(),
            static fn(ReflectionMethod $method): bool => (
                $method->getAttributes(Route::class) !== []
                && !self::isServedByItsOwnClass($method)
            ),
        );

        if ($lost !== null) {
            throw MissingClassRouteException::forMethod($controller->getName(), $lost->getName());
        }
    }

    /**
     * True for a method inherited from a controller that serves its own routes: the class that extends it has
     * nothing to declare, and a `#[Route]` there would only declare the same routes twice.
     */
    private static function isServedByItsOwnClass(ReflectionMethod $method): bool
    {
        $declaring = $method->getDeclaringClass();

        return !$declaring->isAbstract() && $declaring->getAttributes(Route::class) !== [];
    }

    /**
     * Creates a matching route from the reflection of a controller method.
     *
     * @param class-string $file
     * @param Route $classRoute
     * @param ReflectionMethod $method
     * @param list<MatchedRoute> $routes
     *
     * @throws DuplicateRouteException when an earlier method declares the same path and an overlapping method
     */
    private function createRoute(
        string $file,
        Route $classRoute,
        ReflectionMethod $method,
        array $routes,
    ): ?MatchedRoute {
        $attributes = $method->getAttributes(Route::class);
        if ($attributes === []) {
            return null;
        }

        $route = $attributes[0]->newInstance();

        // --- Improved Path Concatenation ---
        $slash = '/';
        $basePath = rtrim($classRoute->path, $slash); // Examples: '' (for '/'), '/admin'
        $methodPath = ltrim($route->path, $slash); // Examples: '', 'users', 'users/{id}'

        if ($methodPath === '') {
            $path = $basePath === '' ? '/' : $basePath;
        } elseif ($basePath === '') {
            $path = '/' . $methodPath;
        } else {
            $path = $basePath . '/' . $methodPath;
        }
        // --- End Improved Path Concatenation ---

        // Extract and canonicalise the allowed HTTP methods for this route: upper-case
        // once at discovery time (HTTP methods are case-insensitive tokens) and drop
        // duplicates so the matching hot path and the Allow header operate on clean data.
        $methods = array_values(array_unique(array_map('strtoupper', $route->methods)));

        // Method-level priority always wins. The class-level value is the default for
        // methods that don't override it (consistent with how `path` concatenation
        // already inherits from the class-level Route). Defaults to 0 when neither
        // declares it explicitly.
        $priority = $route->priority !== 0 ? $route->priority : $classRoute->priority;

        $created = new MatchedRoute(
            className: $file,
            method: $method->getName(),
            arguments: $this->extractParameters($method),
            path: $path,
            name: ($classRoute->name ?? 'default') . '_' . ($route->name ?? 'default'),
            priority: $priority,
            methods: $methods,
        );
        $this->assertUnique($created, $routes);

        return $created;
    }

    /**
     * @return array<string, string>
     */
    private function extractParameters(ReflectionMethod $method): array
    {
        $params = [];
        foreach ($method->getParameters() as $param) {
            $paramType = $param->getType();
            if (!$paramType instanceof ReflectionNamedType) {
                continue;
            }

            $params[$param->getName()] = $paramType->getName();
        }
        return $params;
    }

    /**
     * Refuses a route whose path is already registered for an overlapping set of
     * HTTP methods (a route with no methods accepts all of them): the later one
     * could never be reached.
     *
     * @param list<MatchedRoute> $registered
     *
     * @throws DuplicateRouteException
     */
    public function assertUnique(MatchedRoute $route, array $registered): void
    {
        $methods = array_map('strtoupper', $route->methods);
        foreach ($registered as $existing) {
            if ($existing->path !== $route->path) {
                continue;
            }

            if (
                $existing->methods === []
                || $methods === []
                || array_intersect(array_map('strtoupper', $existing->methods), $methods) !== []
            ) {
                throw DuplicateRouteException::between($existing, $route);
            }
        }
    }
}
