<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trie;

use Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedException;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Exception\IncompatibleRouteTrieException;
use Waffle\Commons\Routing\Matching\RouteSelector;

/**
 * Segment-keyed lookup tree for O(depth) route resolution (AOT-02).
 *
 * The trie is an index over the routes, never a second definition of what a
 * route matches: it resolves every path exactly as the route's
 * {@see \Waffle\Commons\Routing\Matching\RoutePattern} (which the sequential matcher in
 * {@see \Waffle\Commons\Routing\Router} runs) and selects the method through the
 * same {@see RouteSelector}.
 *
 * Both the route path and the request path are split on every `/`, so a
 * trailing, leading or doubled slash is an (empty) segment like any other:
 *
 *   - A *static* segment (e.g. `users`) is a literal key into {@see TrieNode::$static}.
 *   - A segment that is exactly one placeholder whose constraint cannot match a
 *     `/` (e.g. `{id}`, `{id:\d+}`) is a dynamic edge in {@see TrieNode::$dynamic},
 *     one per distinct placeholder, checked against its own constraint.
 *   - Anything else (a placeholder inside a segment, a constraint that can span
 *     `/` such as `{path:.*}` or `{ver:v\d+/\d+}`) stops the indexing: the route
 *     sits on that node with its compiled pattern, tested against the full path.
 *
 * ## Priority
 *
 * {@see self::build()} tags every route with its index in the priority-sorted
 * route list; lookup collects every path-matching candidate from every branch
 * and sorts them by that index, so the winner is the first route in priority
 * order, never a hardcoded "static beats dynamic".
 *
 * The tree is a pure value object, built once per worker from the routes the
 * code declares. Once built it is never mutated, so it is safe to hold for the
 * worker lifetime. Its export to an array and back ({@see self::toArray()},
 * {@see self::fromArray()}, {@see self::isCompatible()}) is deprecated with
 * `route:compile`: no router reads such a file.
 */
final class RouteTrie
{
    /**
     * Version of the {@see self::toArray()} layout; an artifact of another format is rejected.
     *
     * @deprecated since 0.1.0-beta8: no router reads an exported trie; removed in 1.0.0-RC1
     */
    #[\Deprecated(message: 'no router reads an exported trie', since: '0.1.0-beta8')]
    public const int FORMAT = self::ARTIFACT_FORMAT;

    private const int ARTIFACT_FORMAT = 2;

    private function __construct(
        private readonly TrieNode $root,
    ) {}

    /**
     * Builds a trie from the discovered (priority-sorted) route list.
     *
     * @param list<MatchedRoute> $routes
     */
    public static function build(array $routes): self
    {
        $root = new TrieNode();
        foreach ($routes as $order => $route) {
            $root->add($route, $order);
        }

        return new self($root);
    }

    /**
     * Whether an array is a well-formed {@see self::toArray()} artifact of the
     * current format.
     *
     * @deprecated since 0.1.0-beta8: no router reads an exported trie, build() makes one from the routes; removed in
     *             1.0.0-RC1
     */
    #[\Deprecated(message: 'no router reads an exported trie; build() makes one from the routes', since: '0.1.0-beta8')]
    public static function isCompatible(array $data): bool
    {
        try {
            self::rootOf($data);
        } catch (IncompatibleRouteTrieException) {
            return false;
        }

        return true;
    }

    /**
     * Rehydrates a trie from its {@see self::toArray()} representation.
     *
     * @deprecated since 0.1.0-beta8: no router reads an exported trie, build() makes one from the routes; removed in
     *             1.0.0-RC1
     *
     * @throws IncompatibleRouteTrieException when the array is not a well-formed artifact of the current format
     */
    #[\Deprecated(message: 'no router reads an exported trie; build() makes one from the routes', since: '0.1.0-beta8')]
    public static function fromArray(array $data): self
    {
        return new self(self::rootOf($data));
    }

    /**
     * The root of a well-formed artifact of the current format, every node checked.
     *
     * @throws IncompatibleRouteTrieException
     */
    private static function rootOf(array $data): TrieNode
    {
        $found = $data['format'] ?? null;
        if ($found !== self::ARTIFACT_FORMAT) {
            throw IncompatibleRouteTrieException::forFormat(
                is_int($found) ? (string) $found : 'none',
                self::ARTIFACT_FORMAT,
            );
        }

        $root = $data['root'] ?? null;
        if (!$root instanceof TrieNode) {
            throw IncompatibleRouteTrieException::malformed(self::ARTIFACT_FORMAT, 'its root is not a trie node');
        }

        $defect = TrieArtifact::defect($root);
        if ($defect !== null) {
            throw IncompatibleRouteTrieException::malformed(self::ARTIFACT_FORMAT, $defect);
        }

        return $root;
    }

    /**
     * The trie as the artifact the AOT build step caches via `serialize()` +
     * base64: the format stamp and the root node (the nodes, routes, patterns and
     * placeholders are plain objects that round-trip exactly).
     *
     * @deprecated since 0.1.0-beta8: no router reads an exported trie; removed in 1.0.0-RC1
     *
     * @return array{format: int, root: TrieNode}
     */
    #[\Deprecated(message: 'no router reads an exported trie', since: '0.1.0-beta8')]
    public function toArray(): array
    {
        return ['format' => self::ARTIFACT_FORMAT, 'root' => $this->root];
    }

    /**
     * Resolves the matching route for a method + path (or null on a path miss),
     * raising a 405 when the path matches but the HTTP method does not.
     *
     * @throws MethodNotAllowedException
     */
    public function match(string $method, string $path): ?MatchedRoute
    {
        $candidates = $this->collect($this->root, $path, explode('/', $path), 0, []);

        usort($candidates, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        return RouteSelector::select($method, array_column($candidates, 'route'));
    }

    /**
     * Walks the trie collecting every route whose path matches, with its params
     * and build-time order. Every branch is explored so the caller can pick the
     * priority winner.
     *
     * @param list<string>          $segments
     * @param array<string, string> $params
     * @return list<array{order: int, route: MatchedRoute}>
     */
    private function collect(TrieNode $node, string $path, array $segments, int $index, array $params): array
    {
        $out = [];
        foreach ($node->patternRoutes as $entry) {
            $captured = $entry['pattern']->match($path);
            if ($captured !== null) {
                $out[] = ['order' => $entry['order'], 'route' => $entry['route']->withParams($captured)];
            }
        }

        $segment = $segments[$index] ?? null;
        if ($segment === null) {
            foreach ($node->routes as $entry) {
                $out[] = ['order' => $entry['order'], 'route' => $entry['route']->withParams($params)];
            }

            return $out;
        }

        $static = $node->static[$segment] ?? null;
        if ($static !== null) {
            array_push($out, ...$this->collect($static, $path, $segments, $index + 1, $params));
        }

        foreach ($node->dynamic as $edge) {
            if (!$edge['placeholder']->accepts($segment)) {
                continue;
            }

            $childParams = $params;
            $childParams[$edge['placeholder']->name] = $segment;
            array_push($out, ...$this->collect($edge['node'], $path, $segments, $index + 1, $childParams));
        }

        return $out;
    }
}
