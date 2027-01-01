<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trie;

use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Matching\RoutePattern;

/**
 * Checks the shape of every node of a rehydrated {@see RouteTrie} artifact
 * before the trie serves a request: each child is a {@see TrieNode}, each
 * dynamic edge a {@see SegmentPlaceholder} and a node, each entry an order and
 * a route (and a pattern), and no node is reached twice.
 *
 * @internal
 *
 * @deprecated since 0.1.0-beta8, with {@see RouteTrie::fromArray()}; removed in 1.0.0-RC1
 */
final readonly class TrieArtifact
{
    /**
     * What is wrong with the tree under a root, or null when it is well formed.
     */
    public static function defect(TrieNode $root): ?string
    {
        $seen = [];
        $pending = [$root];
        while ($pending !== []) {
            $node = array_pop($pending);
            $id = spl_object_id($node);
            if ($seen[$id] ?? false) {
                return 'a node is reached twice';
            }

            $seen[$id] = true;
            $defect =
                self::staticDefect($node->static, $pending)
                ?? self::dynamicDefect($node->dynamic, $pending)
                ?? self::entryDefect($node->routes, false)
                ?? self::entryDefect($node->patternRoutes, true);
            if ($defect !== null) {
                return $defect;
            }
        }

        return null;
    }

    /**
     * @param list<TrieNode> $pending
     */
    private static function staticDefect(array $children, array &$pending): ?string
    {
        foreach ($children as $child) {
            if (!$child instanceof TrieNode) {
                return 'a static child is not a trie node';
            }

            $pending[] = $child;
        }

        return null;
    }

    /**
     * @param list<TrieNode> $pending
     */
    private static function dynamicDefect(array $edges, array &$pending): ?string
    {
        foreach ($edges as $edge) {
            $placeholder = is_array($edge) ? $edge['placeholder'] ?? null : null;
            $child = is_array($edge) ? $edge['node'] ?? null : null;
            if (!$placeholder instanceof SegmentPlaceholder || !$child instanceof TrieNode) {
                return 'a dynamic edge is not a placeholder and a trie node';
            }

            $pending[] = $child;
        }

        return null;
    }

    private static function entryDefect(array $entries, bool $withPattern): ?string
    {
        foreach ($entries as $entry) {
            $order = is_array($entry) ? $entry['order'] ?? null : null;
            $route = is_array($entry) ? $entry['route'] ?? null : null;
            $pattern = is_array($entry) ? $entry['pattern'] ?? null : null;
            if (!is_int($order) || !$route instanceof MatchedRoute) {
                return $withPattern
                    ? 'a pattern entry is not an order, a route and a pattern'
                    : 'a route entry is not an order and a route';
            }

            if ($withPattern && !$pattern instanceof RoutePattern) {
                return 'a pattern entry is not an order, a route and a pattern';
            }
        }

        return null;
    }
}
