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
 * matcher. Nodes are written only by {@see RouteTrie::build()}; a built trie
 * is never written to again, so it is safe to hold for the worker lifetime. The
 * AOT artifact serialises the nodes themselves ({@see RouteTrie::toArray()}).
 *
 * Every route is stored alongside its build-time `order`, the index it held in
 * the priority-sorted route list: resolution sorts the candidates by that order,
 * which reproduces "first match in priority order wins".
 *
 * @internal
 */
#[WorkerSafe(
    scope: 'boot-time',
    reason: 'written only while RouteTrie::build() assembles the tree; a built trie is never written to again and is safe to hold for the worker lifetime',
)]
final class TrieNode
{
    /** @var array<string, TrieNode> Static segment children, keyed by literal segment. */
    public array $static = [];

    /**
     * Dynamic children, one per distinct placeholder segment (so sibling routes
     * keep their own name and constraint), keyed by the segment's source text.
     *
     * @var array<string, array{placeholder: SegmentPlaceholder, node: TrieNode}>
     */
    public array $dynamic = [];

    /** @var list<array{order: int, route: MatchedRoute}> Routes whose path ends at this node. */
    public array $routes = [];

    /**
     * Routes the segment index cannot express past this node (a placeholder
     * inside a segment, a constraint that can span `/`): the request is tested
     * against the route's compiled pattern whenever the walk reaches this node.
     *
     * @var list<array{order: int, route: MatchedRoute, pattern: RoutePattern}>
     */
    public array $patternRoutes = [];

    /**
     * Indexes a route below this (root) node, tagged with its build-time order:
     * literal segments become static children, segment-local placeholders dynamic
     * children; the first segment the index cannot express (or a repeated
     * placeholder name) leaves the route on that node with its compiled pattern.
     */
    public function add(MatchedRoute $route, int $order): void
    {
        $node = $this;
        $names = [];
        foreach (explode('/', $route->path) as $segment) {
            if (!str_contains($segment, '{')) {
                $node = $node->staticChild($segment);
                continue;
            }

            $placeholder = SegmentPlaceholder::parse($segment);
            if ($placeholder === null || in_array($placeholder->name, $names, true)) {
                $node->patternRoutes[] = [
                    'order' => $order,
                    'route' => $route,
                    'pattern' => RoutePattern::compile($route->path),
                ];

                return;
            }

            $names[] = $placeholder->name;
            $node = $node->dynamicChild($segment, $placeholder);
        }

        $node->routes[] = ['order' => $order, 'route' => $route];
    }

    /**
     * Returns (creating if absent) the static child for a literal segment.
     */
    private function staticChild(string $segment): self
    {
        return $this->static[$segment] ??= new self();
    }

    /**
     * Returns (creating if absent) the dynamic child for a placeholder segment.
     */
    private function dynamicChild(string $segment, SegmentPlaceholder $placeholder): self
    {
        $this->dynamic[$segment] ??= ['placeholder' => $placeholder, 'node' => new self()];

        return $this->dynamic[$segment]['node'];
    }
}
