<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Helper\Orphan;

/** Inherits a route from an abstract class and declares no prefix: nothing would serve that route. */
final class InheritingController extends AbstractCrudController {}
