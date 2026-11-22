<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing;

use Generator;
use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use Psr\Http\Message\ServerRequestInterface;
use Waffle\Commons\Contracts\Cache\CacheInterface;
use Waffle\Commons\Contracts\Cache\Exception\CacheBackendUnavailableExceptionInterface;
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
    private const string CACHE_KEY = 'waffle.routes.discovered';

    private const string TRIE_CACHE_KEY = 'waffle.routes.trie';

    /**
     * Always false: discovery keeps its own file list. Read by nothing.
     *
     * @var array<array-key, string>|false
     *
     * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1.
     */
    private(set) array|false $files = false;

    /**
     * @var list<MatchedRoute>
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'boot-time trie/route assembly; built once in boot() (or rehydrated from cache) and frozen for the worker lifetime',
    )]
    public array $routes {
        set => $this->routes = $value;
    }

    private readonly RouteDiscoverer $discoverer;

    /**
     * Prebuilt static lookup tree (AOT-02). Built once at {@see self::boot()} (or
     * loaded from cache) and frozen for the worker lifetime: lookups walk it in
     * O(depth) instead of the sequential `foreach`. Null when routes are seeded
     * directly (e.g. via the public `routes` setter in tests) without a boot
     * pass, in which case {@see self::resolve()} transparently falls back to the
     * sequential matcher — behaviour is identical either way.
     */
    #[WorkerSafe(
        scope: 'boot-time',
        reason: 'boot-time trie/route assembly; built once in boot() (or rehydrated from cache) and frozen for the worker lifetime',
    )]
    private ?RouteTrie $trie = null;

    /** @var array<string, RoutePattern> Compiled route patterns keyed by route path (compile-once cache). */
    #[WorkerSafe(
        reason: 'compile-once PCRE memo keyed by route path; bounded by the frozen route list, derived data only, identical for every request',
    )]
    private array $compiledPatterns = [];

    public function __construct(
        /**
         * The controller directory the router was built with. Read by nothing.
         *
         * @deprecated since 0.1.0-beta8, removed in 1.0.0-RC1.
         */
        private(set) string|false $directory,
        private readonly ?CacheInterface $cache = null,
        private readonly TracerInterface $tracer = new NullTracer(),
    ) {
        $this->routes = [];

        $this->discoverer = new RouteDiscoverer(directory: $directory);
    }

    /**
     * Builds the route table once per worker: from the cache when it holds one (AOT-02),
     * otherwise by discovery. An unreachable cache backend is a miss, never a failed boot
     * (RFC-013 §4): a worker that starts or recycles while Redis is down discovers its
     * routes and keeps serving.
     */
    #[\Override]
    public function boot(ContainerInterface $container): static
    {
        if ($this->cache !== null) {
            try {
                // AOT-02: prefer the prebuilt trie artifact when one was cached at
                // build time — it rehydrates without re-walking the route list.
                // An artifact of another trie format (an older build) is ignored and
                // the trie is rebuilt from the route list below.
                $cachedTrie = $this->cache->get(self::TRIE_CACHE_KEY);
                if (is_array($cachedTrie) && RouteTrie::isCompatible($cachedTrie)) {
                    $this->trie = RouteTrie::fromArray($cachedTrie);
                }

                $cachedRoutes = $this->cache->get(self::CACHE_KEY);
                if (is_array($cachedRoutes) && $this->isMatchedRouteList($cachedRoutes)) {
                    // The cached payload is already sorted by priority at write time —
                    // hydrate it verbatim instead of paying for a redundant sort.
                    $this->routes = $cachedRoutes;
                    // No prebuilt trie artifact (routes cached by an older build): build
                    // it from the hydrated list so matching stays O(depth).
                    $this->trie ??= RouteTrie::build($this->routes);

                    return $this;
                }
            } catch (CacheBackendUnavailableExceptionInterface) {
                // The backend is down, or went away between the two reads: drop any
                // half-read artifact so the trie is rebuilt from the discovered routes.
                $this->trie = null;
            }
        }

        $discovered = $this->discoverer->discover($container);
        // Catch-all routes (priority: -1000, etc.) sit at the tail; high-priority
        // routes are evaluated first. usort() is stable enough on PHP 8.5 to keep
        // declaration order within a single priority bucket.
        usort($discovered, static fn(MatchedRoute $a, MatchedRoute $b): int => $b->priority <=> $a->priority);
        $this->routes = $discovered;
        $this->storeRoutes();

        // Build the static lookup tree from the freshly-sorted route list (unless
        // a prebuilt artifact was already loaded above).
        $this->trie ??= RouteTrie::build($this->routes);

        return $this;
    }

    /**
     * Writes the discovered table for the next worker that boots. A backend that is
     * down only costs that worker a discovery pass, so the failure stops here.
     */
    private function storeRoutes(): void
    {
        try {
            $this->cache?->set(self::CACHE_KEY, $this->routes);
        } catch (CacheBackendUnavailableExceptionInterface) {
            return;
        }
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

    /**
     * Narrows a freshly-thawed cache payload to the strict `list<MatchedRoute>` shape
     * the property requires. Stale or hand-rolled cache entries (e.g., legacy arrays
     * surviving a deploy) are rejected so the router re-discovers from source.
     *
     * @param array<array-key, mixed> $candidate
     * @phpstan-assert-if-true list<MatchedRoute> $candidate
     */
    private function isMatchedRouteList(array $candidate): bool
    {
        foreach ($candidate as $entry) {
            if (!$entry instanceof MatchedRoute) {
                return false;
            }
        }
        return true;
    }
}
