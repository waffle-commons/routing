<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Extended;

use Waffle\Commons\Contracts\Routing\Attribute\Route;

#[Route('/base', name: 'base')]
class BaseController
{
    #[Route('/', name: 'index')]
    public function index(): string
    {
        return static::class;
    }
}
