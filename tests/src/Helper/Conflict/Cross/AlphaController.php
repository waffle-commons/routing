<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Conflict\Cross;

use Waffle\Commons\Contracts\Routing\Attribute\Route;

/** Declares GET /clash, like its sibling: discovery must refuse the pair. */
#[Route('/')]
final class AlphaController
{
    #[Route('/clash', name: 'clash', methods: ['GET'])]
    public function clash(): string
    {
        return 'Alpha';
    }
}
