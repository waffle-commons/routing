<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Router;

use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Router;
use Waffle\Commons\Routing\Trie\RouteTrie;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\Controller\CatchAllController;
use WaffleTests\Commons\Routing\Helper\Controller\TempController;
use WaffleTests\Commons\Routing\Helper\MockContainer;
use WaffleTests\Commons\Routing\Helper\RouteSeeder;

/**
 * Covers the AOT-02 trie wiring inside {@see Router}: a trie is built at boot, and a
 * router seeded without one matches sequentially. The matching itself is identical
 * (proven exhaustively in {@see \WaffleTests\Commons\Routing\Trie\RouteTrieTest}).
 */
#[CoversClass(Router::class)]
#[CoversClass(RouteTrie::class)]
final class RouterTrieIntegrationTest extends TestCase
{
    private MockContainer $container;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->container = new MockContainer();
        $this->container->set(TempController::class, new TempController());
        $this->container->set(CatchAllController::class, new CatchAllController());
    }

    public function testBootBuildsTrieFromDiscovery(): void
    {
        $router = new Router(directory: 'tests/src/Helper/Controller');
        $router->boot(container: $this->container);

        static::assertInstanceOf(RouteTrie::class, $this->trieOf($router));
        // Matching through the trie resolves a known fixture route.
        static::assertSame('user_users_list', $this->matchPath($router, 'GET', '/users')?->name);
    }

    public function testRoutesSeededDirectlyUseSequentialFallback(): void
    {
        // No boot pass → trie stays null → matchRequest() runs the sequential loop.
        $router = RouteSeeder::seed(new Router(directory: false), [
            new MatchedRoute(
                className: TempController::class,
                method: 'list',
                arguments: [],
                path: '/direct',
                name: 'direct_list',
                methods: ['GET'],
            ),
        ]);

        static::assertNull($this->trieOf($router));
        static::assertSame('direct_list', $this->matchPath($router, 'GET', '/direct')?->name);
    }

    private function trieOf(Router $router): ?RouteTrie
    {
        $prop = new \ReflectionProperty(Router::class, 'trie');
        $value = $prop->getValue($router);

        return $value instanceof RouteTrie ? $value : null;
    }

    private function matchPath(Router $router, string $method, string $path): ?MatchedRoute
    {
        $uri = $this->createStub(UriInterface::class);
        $uri->method('getPath')->willReturn($path);
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getUri')->willReturn($uri);
        $request->method('getMethod')->willReturn($method);

        return $router->matchRequest($request);
    }
}
