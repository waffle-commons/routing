<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Orphan;

use Waffle\Commons\Contracts\Routing\Attribute\Route;

/** Its method declares a route, its class does not: discovery must refuse it. */
final class OrphanRouteController
{
    public function helper(): void {}

    #[Route('/orphan', name: 'orphan')]
    public function show(): string
    {
        return 'orphan';
    }
}
