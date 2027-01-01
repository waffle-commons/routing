<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Extended;

/** Extends a controller that serves its own routes: a `#[Route]` here would declare them twice. */
final class ChildController extends BaseController {}
