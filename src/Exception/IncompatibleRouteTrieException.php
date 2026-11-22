<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Exception;

use UnexpectedValueException;

/**
 * A cached route-trie artifact was written in another format than the one this
 * routing build reads: rebuild it (`route:compile`) or let the router rebuild the
 * trie from the route list.
 */
final class IncompatibleRouteTrieException extends UnexpectedValueException
{
    public static function forFormat(string $found, int $expected): self
    {
        return new self(sprintf('Route trie artifact format %s is not the supported format %d.', $found, $expected));
    }
}
