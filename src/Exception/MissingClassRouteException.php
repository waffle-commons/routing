<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Exception;

use LogicException;
use Waffle\Commons\Contracts\Exception\WaffleExceptionInterface;

/**
 * A controller method declares `#[Route]` and its class does not. Discovery reads only the classes that carry the
 * attribute, so the route would answer 404 without a word: it is refused instead.
 */
final class MissingClassRouteException extends LogicException implements WaffleExceptionInterface
{
    public static function forMethod(string $controller, string $method): self
    {
        return new self(sprintf(
            '%1$s::%2$s() declares #[Route], but %1$s does not, so the route would never be served. '
            . "Add #[Route('/')] to the class, or a path prefix of your choice.",
            $controller,
            $method,
        ));
    }
}
