<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Exception;

use UnexpectedValueException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * A route-trie artifact was written in another format than the one this routing
 * build reads, or one of its nodes is malformed: rebuild it (`route:compile`), or
 * build the trie from the route list ({@see \Waffle\Commons\Routing\Trie\RouteTrie::build()}).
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
