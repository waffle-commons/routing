<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trait;

/**
 * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1: no framework class uses it.
 */
#[\Deprecated(message: 'no framework class uses it; split the path in your own code', since: '0.1.0-beta8')]
trait RequestTrait
{
    /**
     * Splits a URI path on `/` (a URI separator, whatever the host OS).
     *
     * @return list<string>
     */
    public function getPathUri(string $path): array
    {
        return explode(separator: '/', string: $path);
    }
}
