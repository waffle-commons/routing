<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Router;

use PHPUnit\Framework\Attributes\CoversClass;
use Waffle\Commons\Routing\Exception\DuplicateRouteException;
use Waffle\Commons\Routing\Exception\MissingClassRouteException;
use Waffle\Commons\Routing\RouteDiscoverer;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\Controller\TempController;
use WaffleTests\Commons\Routing\Helper\Extended\BaseController;
use WaffleTests\Commons\Routing\Helper\MockContainer;
use WaffleTests\Commons\Routing\Helper\Orphan\InheritingController;

#[CoversClass(RouteDiscoverer::class)]
#[CoversClass(DuplicateRouteException::class)]
#[CoversClass(MissingClassRouteException::class)]
final class RouteDiscovererTest extends TestCase
{
    private ?string $tempDir = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/waffle_discoverer_' . uniqid();
        mkdir($this->tempDir);
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    public function testDiscoverReturnsEmptyArrayIfDirectoryIsFalse(): void
    {
        $discoverer = new RouteDiscoverer(directory: false);

        // Mock container not needed since discover checks files first
        $container = $this->createStub(\Waffle\Commons\Contracts\Container\ContainerInterface::class);

        static::assertEmpty($discoverer->discover($container));
    }

    public function testDiscoverReturnsEmptyArrayIfDirectoryIsEmpty(): void
    {
        $discoverer = new RouteDiscoverer(directory: $this->tempDir);
        $container = $this->createStub(\Waffle\Commons\Contracts\Container\ContainerInterface::class);

        static::assertEmpty($discoverer->discover($container));
    }

    /**
     * The directory is scanned when routes are discovered, not when the discoverer
     * is built: a router whose routes come from the cache never walks the tree.
     */
    public function testDiscoverScansTheDirectoryWhenCalled(): void
    {
        $discoverer = new RouteDiscoverer(directory: $this->tempDir);
        $copy = $this->tempDir . '/TempController.php';
        copy(__DIR__ . '/../Helper/Controller/TempController.php', $copy);

        try {
            static::assertCount(5, $discoverer->discover(new MockContainer()));
        } finally {
            unlink($copy);
        }
    }

    public function testDiscoverFindsRoutes(): void
    {
        // Point to the Helper/Controller directory where TempController resides
        $directory = __DIR__ . '/../Helper/Controller';
        $discoverer = new RouteDiscoverer(directory: $directory);

        $container = new MockContainer();
        // Register TempController so RouteParser can instantiate it
        $container->set(TempController::class, new TempController());

        $routes = $discoverer->discover($container);

        static::assertNotEmpty($routes);
        // TempController has 5 routes.
        // NoRouteController has 0 routes.
        // AbstractUninstantiable has 0 routes.
        // PathConcatenationController has 3 routes.
        // ComplexParametersController has 2 routes.
        // TypedRootController has 1 route (the no-Route method is skipped).
        // CatchAllController has 1 route (sorted to the tail by priority: -1000).
        // Total should be 12.
        static::assertCount(12, $routes);
    }

    public function testDiscoverRefusesTheSameRouteDeclaredByTwoControllers(): void
    {
        $discoverer = new RouteDiscoverer(directory: __DIR__ . '/../Helper/Conflict/Cross');

        $this->expectException(DuplicateRouteException::class);
        $this->expectExceptionMessage('declares GET /clash, already declared by');
        $discoverer->discover(new MockContainer());
    }

    public function testDiscoverStopsAtAControllerWithoutAClassRoute(): void
    {
        $discoverer = new RouteDiscoverer(directory: __DIR__ . '/../Helper/Orphan');

        $this->expectException(MissingClassRouteException::class);
        $this->expectExceptionMessage(InheritingController::class . '::list() declares #[Route]');
        $discoverer->discover(new MockContainer());
    }

    public function testDiscoverFindsTheRoutesOfAnExtendedControllerOnce(): void
    {
        $routes = new RouteDiscoverer(directory: __DIR__ . '/../Helper/Extended')->discover(new MockContainer());

        static::assertCount(1, $routes);
        static::assertSame(BaseController::class, $routes[0]->className ?? null);
    }

    public function testDiscoverContainerParameterIsDeprecated(): void
    {
        $doc = new \ReflectionMethod(RouteDiscoverer::class, 'discover')->getDocComment();

        static::assertIsString($doc);
        static::assertMatchesRegularExpression(
            '/@param ContainerInterface \$_container not used; the parameter is deprecated\s+\*\s+since 0\.1\.0-beta8, removed in 1\.0\.0-RC1/',
            $doc,
        );
    }
}
