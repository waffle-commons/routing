<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Router;

use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Waffle\Commons\Contracts\Cache\CacheInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Router;
use Waffle\Commons\Routing\Trie\RouteTrie;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\Controller\TempController;
use WaffleTests\Commons\Routing\Helper\MockContainer;

/**
 * The controllers' `#[Route]` attributes are the router's only source: a table in a shared cache, whether another
 * build left it there or someone wrote it, changes no route.
 */
#[CoversClass(Router::class)]
final class RouterSourceOfTruthTest extends TestCase
{
    public function testATableHeldByTheCacheChangesNoRoute(): void
    {
        // `/users` handed to another action and opened to DELETE, and a route the code no longer declares.
        $forged = [
            self::route('/users', 'forged_users', ['GET', 'DELETE']),
            self::route('/retired', 'retired', ['GET']),
        ];
        $cache = $this->createStub(CacheInterface::class);
        $cache
            ->method('get')
            ->willReturnMap([
                ['waffle.routes.discovered', null, $forged],
                ['waffle.routes.trie', null, ['format' => 2, 'root' => RouteTrie::build($forged)]],
            ]);

        $router = new Router(directory: 'tests/src/Helper/Controller', cache: $cache);
        $router->boot(container: new MockContainer());

        static::assertSame('user_users_list', $this->matchPath($router, 'GET', '/users')?->name);
        static::assertSame('catchall_fallback', $this->matchPath($router, 'GET', '/retired')?->name);
        static::assertSame(self::discoveredWithoutACache(), self::names($router));
    }

    /** A worker learns its routes with the cache backend down, and waits for no timeout. */
    public function testTheCacheIsNeitherReadNorWritten(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(static::never())->method(static::anything());

        $router = new Router(directory: 'tests/src/Helper/Controller', cache: $cache);
        $router->boot(container: new MockContainer());

        static::assertNotEmpty($router->routes);
    }

    /**
     * @return list<string>
     */
    private static function discoveredWithoutACache(): array
    {
        return self::names(new Router(directory: 'tests/src/Helper/Controller')->boot(container: new MockContainer()));
    }

    /**
     * @return list<string>
     */
    private static function names(Router $router): array
    {
        return array_map(static fn(MatchedRoute $route): string => $route->name, $router->routes);
    }

    /**
     * @param list<string> $methods
     */
    private static function route(string $path, string $name, array $methods): MatchedRoute
    {
        return new MatchedRoute(
            className: TempController::class,
            method: 'delete',
            arguments: [],
            path: $path,
            name: $name,
            priority: 1000,
            methods: $methods,
        );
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
