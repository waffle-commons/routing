<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Attribute;

use Attribute;

/**
 * @deprecated since 0.1.0-beta8: `#[Route]` no longer takes `arguments:` (D-134), its only use; a route's values come
 *             from its path and the action's parameters; removed in 1.0.0-RC1
 */
#[Attribute]
final class Argument
{
    public function __construct(
        public string $classType,
        public string $paramName,
        public bool $required = true,
    ) {}
}
