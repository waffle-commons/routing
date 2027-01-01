<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Orphan;

use Waffle\Commons\Contracts\Routing\Attribute\Route;

/** Its concrete children serve its routes, each under its own class-level prefix. */
abstract class AbstractCrudController
{
    #[Route('/', name: 'list')]
    public function list(): string
    {
        return static::class;
    }
}
