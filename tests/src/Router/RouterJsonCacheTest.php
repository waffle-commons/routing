<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Router;

use ArrayObject;
use PHPUnit\Framework\Attributes\CoversClass;
use Waffle\Commons\Contracts\Cache\CacheInterface;
use Waffle\Commons\Routing\Router;
use Waffle\Commons\Routing\RouteTableCodec;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\MockContainer;

/**
 * A cache adapter that stores JSON gives back arrays, never objects: the route
 * table must survive that round trip, or every worker re-discovers its routes.
 */
#[CoversClass(Router::class)]
#[CoversClass(RouteTableCodec::class)]
final class RouterJsonCacheTest extends TestCase
{
    public function testRouteTableSurvivesAJsonCacheRoundTrip(): void
    {
        $cache = $this->jsonCache();

        $first = new Router(directory: 'tests/src/Helper/Controller', cache: $cache);
        $first->boot(container: new MockContainer());

        // Directory points nowhere: only the cache can supply the routes.
        $second = new Router(directory: __DIR__ . '/NonExistentDirectory', cache: $cache);
        $second->boot(container: new MockContainer());

        static::assertNotEmpty($second->routes);
        static::assertEquals($first->routes, $second->routes);
    }

    public function testMalformedEntriesAreRejected(): void
    {
        $valid = ['className' => self::class, 'method' => 'm', 'arguments' => [], 'path' => '/p', 'name' => 'n'];

        static::assertNotNull(RouteTableCodec::decode([$valid + ['priority' => 3, 'methods' => ['GET']]]));
        static::assertNull(RouteTableCodec::decode(['not-an-entry']));
        static::assertNull(RouteTableCodec::decode([['className' => 'No\\Such\\Class'] + $valid]));
        static::assertNull(RouteTableCodec::decode([['method' => ''] + $valid]));
        static::assertNull(RouteTableCodec::decode([['path' => '0'] + $valid]));
        static::assertNull(RouteTableCodec::decode([['name' => ''] + $valid]));
        static::assertNull(RouteTableCodec::decode([['arguments' => 'x'] + $valid]));
        // D-137: a cached argument table maps a parameter name to its type name, strings only.
        static::assertNull(RouteTableCodec::decode([['arguments' => ['id' => 42]] + $valid]));
        static::assertNull(RouteTableCodec::decode([['arguments' => ['int']] + $valid]));
        $typed = RouteTableCodec::decode([['arguments' => ['id' => 'int']] + $valid]);
        static::assertSame(['id' => 'int'], $typed[0]->arguments ?? null);
        static::assertNull(RouteTableCodec::decode([['priority' => 'high'] + $valid]));
        static::assertNull(RouteTableCodec::decode([['methods' => [1]] + $valid]));
        static::assertNull(RouteTableCodec::decode([['methods' => 'GET'] + $valid]));
    }

    /**
     * A PSR-16 stub that stores every value as JSON, as a JSON cache adapter does.
     */
    private function jsonCache(): CacheInterface
    {
        /** @var ArrayObject<string, string> $store */
        $store = new ArrayObject();
        $cache = $this->createStub(CacheInterface::class);
        $cache
            ->method('set')
            ->willReturnCallback(static function (string $key, $value) use ($store): bool {
                $store[$key] = json_encode($value, JSON_THROW_ON_ERROR);

                return true;
            });
        $cache
            ->method('get')
            ->willReturnCallback(static function (string $key, $default = null) use ($store) {
                $raw = $store->offsetExists($key) ? $store->offsetGet($key) : null;

                return $raw === null ? $default : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            });

        return $cache;
    }
}
