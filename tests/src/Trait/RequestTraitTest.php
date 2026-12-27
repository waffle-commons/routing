<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Trait;

use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use WaffleTests\Commons\Routing\Fixture\RequestTraitUser;

final class RequestTraitTest extends TestCase
{
    /**
     * @deprecated since 0.1.0-beta8: tests the deprecated RequestTrait (B15); removed with it in 1.0.0-RC1
     */
    #[IgnoreDeprecations]
    public function testAClassThatUsesTheTraitIsToldAndStillSplitsPaths(): void
    {
        $this->expectUserDeprecationMessageMatches('/RequestTrait.* is deprecated since 0\.1\.0-beta8/');

        $request = new RequestTraitUser();

        static::assertSame(['', ''], $request->getPathUri('/'));
        static::assertSame(['', 'users', 'list'], $request->getPathUri('/users/list'));
        static::assertSame(['', 'users', '{id}', 'edit'], $request->getPathUri('/users/{id}/edit'));
    }
}
