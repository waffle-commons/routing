<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Fixture;

use Waffle\Commons\Routing\Trait\RequestTrait;

/**
 * A class of an application that splits its paths with the deprecated {@see RequestTrait}.
 *
 * @deprecated since 0.1.0-beta8: uses the deprecated RequestTrait (B15); removed with it in 1.0.0-RC1
 */
final class RequestTraitUser
{
    use RequestTrait;
}
