<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Exception;

use UnexpectedValueException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * A route-trie artifact was written in another format than the one this routing
 * build reads, or one of its nodes is malformed: build the trie from the route
 * list ({@see \Waffle\Commons\Routing\Trie\RouteTrie::build()}).
 *
 * @deprecated since 0.1.0-beta8, with {@see \Waffle\Commons\Routing\Trie\RouteTrie::fromArray()}, its only source;
 *             removed in 1.0.0-RC1
 */
final class IncompatibleRouteTrieException extends UnexpectedValueException implements WaffleExceptionInterface
{
    public static function forFormat(string $found, int $expected): self
    {
        return new self(sprintf('Route trie artifact has format %s; this build reads format %d.', $found, $expected));
    }

    public static function malformed(int $format, string $defect): self
    {
        return new self(sprintf('Route trie artifact (format %d) is malformed: %s.', $format, $defect));
    }
}
