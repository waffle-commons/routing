<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Router;

use PHPUnit\Framework\Attributes\CoversClass;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\DuplicateRouteException;
use Waffle\Commons\Routing\Exception\MissingClassRouteException;
use Waffle\Commons\Routing\RouteParser;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\Conflict\DuplicateRouteController;
use WaffleTests\Commons\Routing\Helper\Controller\AbstractUninstantiable;
use WaffleTests\Commons\Routing\Helper\Controller\ComplexParametersController;
use WaffleTests\Commons\Routing\Helper\Controller\NoRouteController;
use WaffleTests\Commons\Routing\Helper\Controller\PathConcatenationController;
use WaffleTests\Commons\Routing\Helper\Extended\BaseController;
use WaffleTests\Commons\Routing\Helper\Extended\ChildController;
use WaffleTests\Commons\Routing\Helper\Orphan\AbstractCrudController;
use WaffleTests\Commons\Routing\Helper\Orphan\InheritingController;
use WaffleTests\Commons\Routing\Helper\Orphan\OrphanRouteController;

#[CoversClass(RouteParser::class)]
#[CoversClass(DuplicateRouteException::class)]
#[CoversClass(MissingClassRouteException::class)]
final class RouteParserTest extends TestCase
{
    public function testParseReturnsEmptyIfClassDoesNotExist(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse('NonExistent\Class');

        static::assertEmpty($routes);
    }

    public function testParseReturnsEmptyIfClassIsAbstract(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(AbstractUninstantiable::class);

        static::assertEmpty($routes);
    }

    public function testParseRefusesTwoRoutesWithTheSamePathAndMethod(): void
    {
        $parser = new RouteParser();

        $this->expectException(DuplicateRouteException::class);
        $this->expectExceptionMessage(sprintf(
            'Route conflict: %1$s::second() declares GET /duplicate-test/same-path, already declared by %1$s::first().',
            DuplicateRouteController::class,
        ));
        $parser->parse(DuplicateRouteController::class);
    }

    public function testParseRefusesARouteWhoseClassDeclaresNone(): void
    {
        $this->expectException(MissingClassRouteException::class);
        $this->expectExceptionMessage(sprintf(
            '%1$s::show() declares #[Route], but %1$s does not, so the route would never be served. '
            . "Add #[Route('/')] to the class, or a path prefix of your choice.",
            OrphanRouteController::class,
        ));
        new RouteParser()->parse(OrphanRouteController::class);
    }

    public function testParseRefusesARouteInheritedFromAnAbstractClassWithoutAPrefix(): void
    {
        static::assertSame([], new RouteParser()->parse(AbstractCrudController::class));

        $this->expectException(MissingClassRouteException::class);
        $this->expectExceptionMessage(InheritingController::class . '::list() declares #[Route]');
        new RouteParser()->parse(InheritingController::class);
    }

    public function testParseIgnoresAChildOfAControllerThatServesItsOwnRoutes(): void
    {
        static::assertCount(1, new RouteParser()->parse(BaseController::class));
        static::assertSame([], new RouteParser()->parse(ChildController::class));
    }

    public function testParseReturnsEmptyIfClassHasNoRouteAttribute(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(NoRouteController::class);

        static::assertEmpty($routes);
    }

    public function testParseHandlesPathConcatenationCorrectly(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(PathConcatenationController::class);

        static::assertCount(3, $routes);

        // array_column works on arrays of objects via public properties since PHP 7.0.
        $paths = array_column($routes, 'path', 'name');

        // Expected: /base + /absolute -> /base/absolute
        static::assertArrayHasKey('base_absolute', $paths);
        static::assertSame('/base/absolute', $paths['base_absolute']);

        // Expected: /base + relative -> /base/relative
        static::assertArrayHasKey('base_relative', $paths);
        static::assertSame('/base/relative', $paths['base_relative']);

        // Expected: /base + '' -> /base
        static::assertArrayHasKey('base_empty', $paths);
        static::assertSame('/base', $paths['base_empty']);
    }

    public function testParseHandlesComplexParameters(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(ComplexParametersController::class);

        static::assertCount(2, $routes);
        $args = array_column($routes, 'arguments', 'name');

        // Untyped parameter should be skipped (or handled if logic changes)
        // Current logic: if not NamedType, skip.
        static::assertArrayHasKey('default_untyped', $args);
        static::assertEmpty($args['default_untyped']);

        // Union type parameter should be skipped
        static::assertArrayHasKey('default_union', $args);
        static::assertEmpty($args['default_union']);
    }

    public function testParsePropagatesPriorityFromAttributeToMatchedRoute(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(\WaffleTests\Commons\Routing\Helper\Controller\CatchAllController::class);

        static::assertCount(1, $routes);
        $route = $routes[0] ?? null;
        static::assertInstanceOf(MatchedRoute::class, $route);
        // CatchAllController has class-level `priority: -1000`; the method-level
        // Route does not redeclare it, so the inherited class value wins.
        static::assertSame(-1000, $route->priority);
        static::assertSame('catchall_fallback', $route->name);
    }

    public function testParseHandlesEmptyBasePathAndTypedParameter(): void
    {
        $parser = new RouteParser();

        $routes = $parser->parse(\WaffleTests\Commons\Routing\Helper\Controller\TypedRootController::class);

        // Only `show` carries a Route attribute; `notARoute` is intentionally skipped.
        static::assertCount(1, $routes);

        // Narrow $routes[0] for the analyzer; PHPUnit's assertCount above already proves presence at runtime.
        $route = $routes[0] ?? null;
        static::assertInstanceOf(MatchedRoute::class, $route);

        // Class-level Route('/') trims to empty basePath; method path 'items/{id}' triggers the '/' + methodPath branch.
        static::assertSame('/items/{id}', $route->path);
        // ReflectionNamedType extraction populates the typed-parameter map.
        static::assertSame(['id' => 'int'], $route->arguments);
        static::assertSame('root_item', $route->name);
    }
}
