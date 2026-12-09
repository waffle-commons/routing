<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Exception;

use LogicException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;

/**
 * Two handlers declare the same route path for an overlapping set of HTTP
 * methods: the second would never be reached, so discovery refuses the pair.
 */
final class DuplicateRouteException extends LogicException implements WaffleExceptionInterface
{
    public static function between(MatchedRoute $registered, MatchedRoute $duplicate): self
    {
        return new self(sprintf(
            'Route conflict: %s::%s() declares %s %s, already declared by %s::%s().',
            $duplicate->className,
            $duplicate->method,
            $duplicate->methods === [] ? 'ANY' : implode('|', $duplicate->methods),
            $duplicate->path,
            $registered->className,
            $registered->method,
        ));
    }
}
