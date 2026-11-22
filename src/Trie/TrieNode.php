<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trie;

use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Matching\RoutePattern;

/**
 * A single node of the {@see RouteTrie}, reached by consuming one request path
 * segment per level (the path is split on every `/`, so empty segments count).
 *
 * Keeping the tree as typed objects (rather than a nested `array<string, mixed>`)
 * lets the analyzer follow every traversal without `mixed` leaking into the
 * matcher. Nodes are written only by {@see RouteTrie::build()} and
 * {@see self::fromArray()}; a built trie is never written to again, so it is
 * safe to hold for the worker lifetime.
 *
 * Every route is stored alongside its build-time `order`, the index it held in
 * the priority-sorted route list: resolution sorts the candidates by that order,
 * which reproduces "first match in priority order wins".
 *
 * @internal
 */
final class TrieNode
{
    /** @var array<string, TrieNode> Static segment children, keyed by literal segment. */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'mutable only during RouteTrie::build(); a built trie is never written to again and is safe to hold for the worker lifetime',
    )]
    public array $static = [];

    /**
     * Dynamic children, one per distinct placeholder segment (so sibling routes
     * keep their own name and constraint), keyed by the segment's source text.
     *
     * @var array<string, array{placeholder: SegmentPlaceholder, node: TrieNode}>
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'mutable only during RouteTrie::build(); a built trie is never written to again and is safe to hold for the worker lifetime',
    )]
    public array $dynamic = [];

    /** @var list<array{order: int, route: MatchedRoute}> Routes whose path ends at this node. */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'mutable only during RouteTrie::build(); a built trie is never written to again and is safe to hold for the worker lifetime',
    )]
    public array $routes = [];

    /**
     * Routes the segment index cannot express past this node (a placeholder
     * inside a segment, a constraint that can span `/`): the request is tested
     * against the route's compiled pattern whenever the walk reaches this node.
     *
     * @var list<array{order: int, route: MatchedRoute, pattern: RoutePattern}>
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'mutable only during RouteTrie::build(); a built trie is never written to again and is safe to hold for the worker lifetime',
    )]
    public array $patternRoutes = [];

    /**
     * Returns (creating if absent) the static child for a literal segment.
     */
    public function staticChild(string $segment): self
    {
        return $this->static[$segment] ??= new self();
    }

    /**
     * Returns (creating if absent) the dynamic child for a placeholder segment.
     */
    public function dynamicChild(string $segment, SegmentPlaceholder $placeholder): self
    {
        $this->dynamic[$segment] ??= ['placeholder' => $placeholder, 'node' => new self()];

        return $this->dynamic[$segment]['node'];
    }

    /**
     * Flattens this node (recursively) to a plain nested array. Routes, patterns
     * and placeholders stay objects so the AOT build step's `serialize()` + base64
     * dump round-trips exactly (see `Waffle\Commons\Console\Command\RouteCompileCommand`).
     *
     * @return array{
     *     routes: list<array{order: int, route: MatchedRoute}>,
     *     static: array<string, array>,
     *     dynamic: array<string, array{placeholder: SegmentPlaceholder, node: array}>,
     *     patterns: list<array{order: int, route: MatchedRoute, pattern: RoutePattern}>
     * }
     */
    public function toArray(): array
    {
        $static = [];
        foreach ($this->static as $segment => $child) {
            $static[(string) $segment] = $child->toArray();
        }

        $dynamic = [];
        foreach ($this->dynamic as $segment => $edge) {
            $dynamic[(string) $segment] = ['placeholder' => $edge['placeholder'], 'node' => $edge['node']->toArray()];
        }

        return [
            'routes' => $this->routes,
            'static' => $static,
            'dynamic' => $dynamic,
            'patterns' => $this->patternRoutes,
        ];
    }

    /**
     * Rehydrates a node (recursively) from its {@see self::toArray()} shape,
     * defensively narrowing every field so a stale artifact cannot smuggle an
     * unexpected type into the matcher.
     */
    public static function fromArray(array $data): self
    {
        $node = new self();
        $routes = $data['routes'] ?? null;
        $node->routes = is_array($routes) ? self::narrowRoutes($routes) : [];
        $patterns = $data['patterns'] ?? null;
        $node->patternRoutes = is_array($patterns) ? self::narrowPatternRoutes($patterns) : [];

        $static = $data['static'] ?? null;
        foreach (is_array($static) ? $static : [] as $segment => $child) {
            if (!is_array($child)) {
                continue;
            }

            // A numeric segment (`/v/2`) comes back as an int key: keep it.
            $node->static[(string) $segment] = self::fromArray($child);
        }

        $dynamic = $data['dynamic'] ?? null;
        foreach (is_array($dynamic) ? $dynamic : [] as $segment => $edge) {
            $placeholder = is_array($edge) ? $edge['placeholder'] ?? null : null;
            $child = is_array($edge) ? $edge['node'] ?? null : null;
            if ($placeholder instanceof SegmentPlaceholder && is_array($child)) {
                $node->dynamic[(string) $segment] = ['placeholder' => $placeholder, 'node' => self::fromArray($child)];
            }
        }

        return $node;
    }

    /**
     * Narrows a freshly-thawed value to `list<array{order: int, route: MatchedRoute}>`,
     * dropping any entry that does not carry both a valid order and a {@see MatchedRoute}.
     *
     * @return list<array{order: int, route: MatchedRoute}>
     */
    private static function narrowRoutes(array $candidate): array
    {
        $routes = [];
        foreach ($candidate as $entry) {
            $order = is_array($entry) ? $entry['order'] ?? null : null;
            $route = is_array($entry) ? $entry['route'] ?? null : null;
            if (is_int($order) && $route instanceof MatchedRoute) {
                $routes[] = ['order' => $order, 'route' => $route];
            }
        }

        return $routes;
    }

    /**
     * Narrows a freshly-thawed value to the pattern-route shape, dropping any entry
     * that lacks a valid order, a {@see MatchedRoute} or a {@see RoutePattern}.
     *
     * @return list<array{order: int, route: MatchedRoute, pattern: RoutePattern}>
     */
    private static function narrowPatternRoutes(array $candidate): array
    {
        $routes = [];
        foreach ($candidate as $entry) {
            $pattern = is_array($entry) ? $entry['pattern'] ?? null : null;
            if (!$pattern instanceof RoutePattern) {
                continue;
            }

            foreach (self::narrowRoutes([$entry]) as $narrowed) {
                $routes[] = ['order' => $narrowed['order'], 'route' => $narrowed['route'], 'pattern' => $pattern];
            }
        }

        return $routes;
    }
}
