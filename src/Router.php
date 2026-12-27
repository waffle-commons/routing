<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use Generator;
use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use Psr\Http\Message\ServerRequestInterface;
use Waffle\Commons\Contracts\Cache\CacheInterface;
use Waffle\Commons\Contracts\Container\ContainerInterface;
use Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedException;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Contracts\Routing\RouterInterface;
use Waffle\Commons\Contracts\Telemetry\Enum\SpanKind;
use Waffle\Commons\Contracts\Telemetry\NullTracer;
use Waffle\Commons\Contracts\Telemetry\TracerInterface;
use Waffle\Commons\Routing\Matching\RoutePattern;
use Waffle\Commons\Routing\Matching\RouteSelector;
use Waffle\Commons\Routing\Trie\RouteTrie;

final class Router implements RouterInterface
{
    /**
     * Always false: discovery keeps its own file list. Read by nothing.
     *
     * @var array<array-key, string>|false
     *
     * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1.
     */
    #[WorkerSafe(reason: 'deprecated, always false and written by nothing; removed in 1.0.0-RC1')]
    private(set) array|false $files = false;

    /**
     * The routes boot() discovered, highest priority first. Read-only from outside.
     *
     * @var list<MatchedRoute>
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'boot-time trie/route assembly; built once in boot() and frozen for the worker lifetime',
    )]
    public private(set) array $routes;

    private readonly RouteDiscoverer $discoverer;

    /**
     * Static lookup tree (AOT-02). Built once at {@see self::boot()} and frozen for
     * the worker lifetime: lookups walk it in O(depth) instead of the sequential
     * `foreach`. Null before a boot pass, in which case {@see self::resolve()} falls
     * back to the sequential matcher over `routes`; behaviour is identical either way.
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'boot-time trie/route assembly; built once in boot() and frozen for the worker lifetime',
    )]
    private ?RouteTrie $trie = null;

    /** @var array<string, RoutePattern> Compiled route patterns keyed by route path (compile-once cache). */
    #[WorkerSafe(
        reason: 'compile-once PCRE memo keyed by route path; bounded by the frozen route list, derived data only, identical for every request',
    )]
    private array $compiledPatterns = [];

    /**
     * @param CacheInterface|null $cache Not used: the routes come from the code alone. Deprecated since 0.1.0-beta8,
     *        removed in 1.0.0-RC1; name the next argument (`tracer:`) to be ready for it.
     */
    public function __construct(
        /**
         * The controller directory the router was built with. Read by nothing.
         *
         * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1.
         */
        private(set) readonly string|false $directory,
        ?CacheInterface $cache = null,
        private readonly TracerInterface $tracer = new NullTracer(),
    ) {
        $this->routes = [];

        $this->discoverer = new RouteDiscoverer(directory: $directory);
    }

    /**
     * Builds the route table once per worker, from the `#[Route]` attributes under the controller directory. The code
     * is the only source: a table kept in a shared cache can come from another build, or from anyone able to write
     * there. Reading it saved little, since each of its entries loads its controller class.
     */
    #[\Override]
    public function boot(ContainerInterface $container): static
    {
        $discovered = $this->discoverer->discover($container);
        // Catch-all routes (priority: -1000, etc.) sit at the tail; high-priority
        // routes are evaluated first. usort() is stable enough on PHP 8.5 to keep
        // declaration order within a single priority bucket.
        usort($discovered, static fn(MatchedRoute $a, MatchedRoute $b): int => $b->priority <=> $a->priority);
        $this->routes = $discovered;
        $this->trie = RouteTrie::build($discovered);

        return $this;
    }

    /**
     * **Worker safety.** `$span` is a *per-request value*, not a resident service:
     * {@see TracerInterface::startSpan()} mints a fresh span for every call and it
     * is ended in the `finally` below, so annotating it leaks nothing across
     * requests. The audit reads `$span` as a local handle on the injected tracer
     * and reports the `setAttribute()` calls as state mutation; the
     * {@see WorkerSafe} marker records that they are request-scoped by design.
     */
    #[WorkerSafe(
        scope: 'per-request',
        reason: 'transient span minted fresh per matchRequest() call; ended in the finally, never resident state',
    )]
    #[\Override]
    public function matchRequest(ServerRequestInterface $request): ?MatchedRoute
    {
        $span = $this->tracer->startSpan('waffle.routing', SpanKind::Internal);
        $span->setAttribute('http.request.method', $request->getMethod());

        try {
            $route = $this->resolve($request);
            if ($route !== null) {
                $span->setAttribute('http.route', $route->path);
            }

            return $route;
        } finally {
            $span->end();
        }
    }

    /**
     * Resolve the matching route (or null), raising a 405 when only the HTTP method mismatches.
     *
     * Both paths give the same answer: the trie indexes the same compiled route
     * patterns the sequential scan runs, and both select the method through
     * {@see RouteSelector}.
     *
     * @throws MethodNotAllowedException
     */
    private function resolve(ServerRequestInterface $request): ?MatchedRoute
    {
        // AOT-02 fast path: resolve in O(depth) when the static lookup tree is present.
        if ($this->trie !== null) {
            return $this->trie->match($request->getMethod(), $request->getUri()->getPath());
        }

        return RouteSelector::select($request->getMethod(), $this->pathMatches($request->getUri()->getPath()));
    }

    /**
     * Sequential matcher: yields, in priority order, every route whose compiled
     * pattern matches the path, with its params. Lazy, so the scan stops at the
     * first route that accepts the method.
     *
     * @return Generator<int, MatchedRoute>
     */
    private function pathMatches(string $path): Generator
    {
        foreach ($this->routes as $route) {
            // Compile-once memoisation: compilation is pure with respect to the route
            // path, so the result is reused across every request in worker mode. The
            // memo is bounded by the distinct route paths and holds no request state.
            $this->compiledPatterns[$route->path] ??= RoutePattern::compile($route->path);
            $params = $this->compiledPatterns[$route->path]->match($path);
            if ($params !== null) {
                yield $route->withParams($params);
            }
        }
    }

    /**
     * @return list<MatchedRoute>
     */
    #[\Override]
    public function getRoutes(): array
    {
        return $this->routes;
    }
}
