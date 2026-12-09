<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trait;

trait RequestTrait
{
    /**
     * Splits a URI path on `/` (a URI separator, whatever the host OS).
     *
     * @return list<string>
     *
     * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1: used by nothing.
     */
    public function getPathUri(string $path): array
    {
        return explode(separator: '/', string: $path);
    }
}
