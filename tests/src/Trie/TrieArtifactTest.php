<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Trie;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\IncompatibleRouteTrieException;
use Waffle\Commons\Routing\Trie\RouteTrie;
use Waffle\Commons\Routing\Trie\TrieArtifact;
use Waffle\Commons\Routing\Trie\TrieNode;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;

/** @deprecated since 0.1.0-beta8: tests the deprecated export of the trie; removed with it in 1.0.0-RC1 */
#[CoversClass(RouteTrie::class)]
#[CoversClass(TrieArtifact::class)]
#[CoversClass(IncompatibleRouteTrieException::class)]
#[IgnoreDeprecations]
final class TrieArtifactTest extends TestCase
{
    /**
     * @return array{format: int, root: TrieNode}
     */
    private static function artifact(): array
    {
        $route = new MatchedRoute(
            className: 'App\\Controller\\Fixture',
            method: 'handle',
            arguments: [],
            path: '/users/{id}/{rest:.*}',
            name: 'users',
            priority: 0,
            methods: ['GET'],
        );
        $leaf = new MatchedRoute(
            className: 'App\\Controller\\Fixture',
            method: 'handle',
            arguments: [],
            path: '/users/{id}',
            name: 'user',
            priority: 0,
            methods: ['GET'],
        );

        return RouteTrie::build([$route, $leaf])->toArray();
    }

    private static function users(TrieNode $root): TrieNode
    {
        $node = $root->static['']->static['users'] ?? null;
        static::assertInstanceOf(TrieNode::class, $node);

        return $node;
    }

    private static function id(TrieNode $root): TrieNode
    {
        $edge = self::users($root)->dynamic['{id}'] ?? null;
        static::assertIsArray($edge);

        return $edge['node'];
    }

    private static function corrupt(TrieNode $node, string $property, array $value): void
    {
        new \ReflectionProperty(TrieNode::class, $property)->setValue($node, $value);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function defectProvider(): iterable
    {
        yield 'static child' => ['static', 'a static child is not a trie node'];
        yield 'dynamic edge' => ['dynamic', 'a dynamic edge is not a placeholder and a trie node'];
        yield 'route entry' => ['routes', 'a route entry is not an order and a route'];
        yield 'pattern entry' => ['patternRoutes', 'a pattern entry is not an order, a route and a pattern'];
    }

    #[DataProvider('defectProvider')]
    public function testEveryNodeOfTheArtifactIsChecked(string $property, string $defect): void
    {
        $artifact = self::artifact();
        self::corrupt(self::id($artifact['root']), $property, ['x' => 'not-an-entry']);

        static::assertFalse(RouteTrie::isCompatible($artifact));

        $this->expectException(IncompatibleRouteTrieException::class);
        $this->expectExceptionMessage('Route trie artifact (format 2) is malformed: ' . $defect . '.');
        RouteTrie::fromArray($artifact);
    }

    public function testEntriesWithAMissingFieldAreRefused(): void
    {
        $artifact = self::artifact();
        $node = self::id($artifact['root']);
        self::corrupt($node, 'routes', [['order' => 0]]);

        static::assertFalse(RouteTrie::isCompatible($artifact));

        $artifact = self::artifact();
        $node = self::id($artifact['root']);
        $entries = $node->patternRoutes;
        static::assertNotEmpty($entries);
        unset($entries[0]['pattern']);
        self::corrupt($node, 'patternRoutes', $entries);

        static::assertFalse(RouteTrie::isCompatible($artifact));

        $artifact = self::artifact();
        self::corrupt(self::users($artifact['root']), 'dynamic', ['{id}' => ['node' => new TrieNode()]]);

        static::assertFalse(RouteTrie::isCompatible($artifact));
    }

    public function testANodeReachedTwiceIsRefused(): void
    {
        $artifact = self::artifact();
        $users = self::users($artifact['root']);
        self::corrupt($users, 'static', ['loop' => $artifact['root']]);

        $this->expectException(IncompatibleRouteTrieException::class);
        $this->expectExceptionMessage('Route trie artifact (format 2) is malformed: a node is reached twice.');
        RouteTrie::fromArray($artifact);
    }

    public function testAWellFormedArtifactIsAccepted(): void
    {
        $artifact = unserialize(serialize(self::artifact()));
        static::assertIsArray($artifact);

        static::assertTrue(RouteTrie::isCompatible($artifact));
        static::assertSame(['id' => '7'], RouteTrie::fromArray($artifact)->match('GET', '/users/7')?->params);
    }
}
