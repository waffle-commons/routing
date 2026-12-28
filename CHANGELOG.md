# Changelog — waffle-commons/routing

All notable changes to this component are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Released in lockstep with the Waffle Commons umbrella tag.

## [Unreleased]

### Security
- S-B1-02 (MEDIUM, queue).
- S-B1-07 (LOW, queue).
- S-B1-08 (LOW, queue).
- S-A03-04 (LOW, routing).
- Second audit, S-A08-01 (MEDIUM, routing).
- Second audit, S-A03-01 (MEDIUM, skeleton).

### Fixed
- `Router::$directory`, deprecated, is `readonly`, and `Router::$files`, deprecated and always `false`,
  carries `#[WorkerSafe]`: a container's dev-mode compliance scan (DIAG-02, live on every boot since
  D-076) refused a router registered as a shared instance.
- M-http-10.
- M-http-08: the routing classes drop under Mago's kan-defect threshold (Router was 2.65, RouteTrie 2.44): matching, the 405 and the Allow set live in one place, the trie artifact serialises its nodes instead of re-narrowing a nested array, and `mago.toml` now enables `kan-defect` so the score cannot climb back.
- M-http-08 (artifact checks): `RouteTrie::fromArray()` checks every node of a format-2 artifact and throws `IncompatibleRouteTrieException` naming what is malformed; `isCompatible()` refuses such an artifact.
- M-http-14: route discovery throws `DuplicateRouteException`, naming both handlers, when two methods (of one controller or of two) declare the same path for an overlapping HTTP method; the second route used to be dropped silently.
- M-http-13: `Router::$directory` is now set by the constructor (reading it threw) and, with `Router::$files` and `Router::$routes`, loses its pass-through hook.
- M-http-16: `ControllerFinder` parses only files ending in `.php` (a `.php.bak` was parsed), and `RouteDiscoverer` scans the directory in `discover()` instead of its constructor; `RequestTrait::getPathUri()` splits on `/` instead of `DIRECTORY_SEPARATOR`.
- M-http-03 (routing half): `Router` no longer narrows a cached route table through a `mixed` docblock: it no longer reads one (see Changed).
- M-http-19: `TrieNode` declares its boot-time worker-safety exception once, on the class, instead of on each field.

### Deprecated
- `RouteTrie::toArray()`, `fromArray()`, `isCompatible()` and `FORMAT`, with the native `#[\Deprecated]` attribute, and `IncompatibleRouteTrieException`: no router reads an exported trie, `RouteTrie::build()` makes one from the routes. Removed in 1.0.0-RC1, with console's `route:compile`.
- The `$cache` argument of `Router::__construct()`, not used any more (see Changed); removed in 1.0.0-RC1. Drop it, and name the argument after it: `new Router($directory, tracer: $tracer)`.
- `Attribute\Argument`: `#[Route]` no longer takes `arguments:` (D-134), its only use; a route's values come from its path and the action's parameters. Removed in 1.0.0-RC1.
- M-http-13: `Router::$directory` and `Router::$files`, read by nothing; removed in 1.0.0-RC1.
- M-http-16: `Trait\RequestTrait` and its only method, `getPathUri()`, used by nothing: the trait carries the native `#[\Deprecated]` attribute, so a class that uses it is told when it loads. Removed in 1.0.0-RC1.
- M-http-16: the `$_container` parameter of `RouteDiscoverer::discover()`, not used; removed in 1.0.0-RC1.

### Changed
- **A method that carries `#[Route]` in a class that does not stops the boot.** Discovery ignored it without a word, and
  its path answered 404. It now throws `MissingClassRouteException`, which names the method: add `#[Route('/')]` to the
  class, or a path prefix. An abstract class is left alone, and so is a class that extends a controller which already
  serves these routes.
- `Router::$routes` is `public private(set)`: read it, or call `getRoutes()`; writing it from outside throws. Routes come from `boot()` only.
- **The router reads its routes from the code at every boot, and no longer uses the PSR-16 cache.** A worker needs no cache backend to learn its routes, a deployment needs no `cache:clear` for them, and the `waffle.routes.*` keys earlier versions wrote are ignored. Reading the attributes again costs a few milliseconds per worker start: a cache hit already loaded every controller class.
- **The 0.1.0-beta8 routing contracts (FRZ-01).** `MatchedRoute::$arguments` is the parameter-name to type-name map the contract now types (`array<string, string>`, D-137). `DuplicateRouteException` and `IncompatibleRouteTrieException` implement contracts' root `WaffleExceptionInterface` (FRZ-03).
- **Breaking:** requires PHP `^8.5.14` (was `^8.5`), the security release of December 2026.
- CI: TruffleHog v3.100.1 (pinned with its `version:` input), igor-php 0.11.0 (pinned for every step of the igor job), Composer 2.11.2 and the Codecov CLI v11.3.2, each a fixed release.
- Development dependencies: PHPUnit 12.5.45, psalm 6.21.4, igor-php `^0.11.0` and mago `^1.61`. `phpunit.xml` drops `cacheResult`, the PHPUnit 12.5 default.
- `composer igor` runs `scripts/igor-pinned.sh`: igor-php 0.11.0, the release pinned there, kept in `vendor/` after its first download.
- `composer mago` runs `scripts/mago-pinned.sh`: Mago 1.61.0, the release pinned there, checked against its SHA-256 before it runs, kept in `vendor/` after its first download.
- `igor.json`: `Psr\` is back among the safe namespaces, which igor's own defaults include.

## [0.1.0-beta7] — 2026-11

### Fixed
- `Router::boot()` treats an unreachable cache backend as a cache miss (RFC-013 §4). It catches `CacheBackendUnavailableExceptionInterface` on the route-cache reads and write, drops anything read before the failure, and discovers the routes instead. Before, a worker that booted or recycled while Redis was down died on an uncaught `CacheBackendUnavailableException`, so `/healthz` failed with it. Now `/healthz` stays up and `/readyz` reports the outage.

### Changed
- Lockstep version bump with the Beta-7 wave. Development only: the toolchain moved to mago 1.59, psalm 6.20 and igor-php 0.10.1, and `phpunit.xml` now validates against the installed PHPUnit schema.

## [0.1.0-beta6] — 2026-09

**Theme: worker-safety audit coverage.**

### Changed
- **Worker-safety audit coverage.** This component was never audited by `wfl igor`: it had no `igor-php/igor-php` in `require-dev`, so the ecosystem runner silently skipped it for four releases. It now ships `igor.json`, the `composer igor` script, and the dev dependency, and is part of the 0-KO gate.
- **Worker-safety annotations.** With the audit now running, `Router::$routes` / `$trie` (built once in `boot()` and frozen for the worker lifetime), `Router::$compiledPatterns` (a compile-once PCRE memo, bounded by the frozen route list) and `TrieNode`'s build-time fields are declared `#[WorkerSafe]` with explicit reasons — documenting intent that was previously only prose. `Router::matchRequest()` carries a method-level `#[WorkerSafe(scope: 'per-request')]` for the same reason: the audit reads the per-call `waffle.routing` span as a local handle on the injected tracer, but the span is minted fresh per call and ended in the method's own `finally`, so its attributes are request-scoped by design.

### Documentation
- The README now links into the central Diátaxis documentation tree (DOC-02).

## [0.1.0-beta5] — 2026-07-08

**Theme: AOT route preheat & tracing.**

### Added
- **AOT route preheat — `RouteTrie` (AOT-02 / RFC-019).** New `Waffle\Commons\Routing\Trie\RouteTrie` and `TrieNode` index the discovered route list into a segment-keyed lookup tree, so `Router::matchRequest()` resolves in **O(depth)** instead of the sequential `foreach` + per-route PCRE scan. The fast path is reflection-free and behaves identically to the legacy matcher: static / dynamic (`{id}` / `{id:\d+}`) / catch-all (`{path:.*}`) segments, priority parity (candidates from every branch are sorted by their build-time priority index, not a hardcoded static-beats-dynamic rule), and verbatim `405` / `HEAD ⇒ GET` / `OPTIONS` semantics.
- **Root catch-all parity (AOT-03).** A root-mounted catch-all (`/{path:.*}`) is now evaluated at every node — including when the path is exhausted — so it matches the root path `/` exactly as the sequential PCRE matcher did.
- **Trie cache artifact.** `Router::boot()` prefers a prebuilt trie cached under `waffle.routes.trie` (rehydrated via `RouteTrie::fromArray()` without re-walking the route list); when absent it builds the trie from the hydrated/discovered route list. `RouteTrie::toArray()` / `fromArray()` flatten and rehydrate the tree as a plain nested array for the AOT build step to cache. The trie is frozen for the worker lifetime (built once, never mutated).
- **Telemetry spans on route resolution (OBS-01).** `Router` accepts an optional `Waffle\Commons\Contracts\Telemetry\TracerInterface` (defaulting to `NullTracer`). `matchRequest()` opens an internal `waffle.routing` span carrying the `http.request.method` attribute and, on a hit, `http.route`. Route resolution moved into a private `resolve()` so the span wraps the full match — zero overhead when no tracer is wired.

### Changed
- **Cyclomatic-complexity gate enabled.** `mago.toml` now enforces `cyclomatic-complexity` at `threshold = 50` (previously disabled).

### Dependencies
- Lockstep version bump with the Beta-5 wave; `composer.lock` refreshed alongside the umbrella tag.

## [0.1.0-beta4] — 2026-06-13

### Changed
- Lockstep version bump with the Beta-4 wave (security hardening, worker-mode diagnostics, and DX tooling landed in sibling components). No behavioural changes in this component since `0.1.0-beta3`.

## [0.1.0-beta3] — 2026-06-07

**Theme: identity federation & stateless persistence (ecosystem wave).**

### Changed
- Lockstep version bump; `composer.lock` refreshed with the beta-3 dependency wave.

## [0.1.0-beta2.1] — 2026-05-30

### Changed
- Lockstep re-tag of `0.1.0-beta2` (umbrella housekeeping patch) — no source changes in this component.

## [0.1.0-beta2] — 2026-05-29

**Theme: HTTP method correctness — RFC 7231 alignment, route overloading, compiled-pattern cache.**

### Added
- **Route overloading**: `RouteParser` now allows multiple `#[Route]` declarations to share the same path provided their `methods` arrays do not intersect. Enables dispatching `GET /resource` and `POST /resource` to different controller actions.
- **HTTP method filtering**: `Router::matchRequest()` filters matched routes by the request's HTTP method. When the path matches but the method does not, it raises `Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedException` carrying the allowed-methods list.
- **HEAD ⇒ GET fallback** (RFC 7231 §4.3.2): a request with method `HEAD` matches a `GET` route automatically. The controller still produces a body; the framework strips it at response time (handled upstream).
- **Deterministic `Allow` header source**: when raising 405, `Router` merges declared methods, auto-augments with `HEAD` (if `GET` is allowed) and `OPTIONS`, deduplicates, and alphabetically sorts the resulting list. The downstream renderer copies this verbatim into the `Allow` header.
- **Worker-safe compiled-pattern cache**: `Router` memoises PCRE patterns derived from route templates. The cache lives in the resident worker's memory and survives across requests for the worker's lifetime.

### Changed
- HTTP method names are now canonicalised (upper-case) and deduplicated at discovery time, not at match time. Catches typos like `#[Route(methods: ['get'])]` at boot rather than silently miss-routing at runtime.
- `src/Attribute/Route.php` **removed**. The canonical `#[Route]` attribute now lives at `Waffle\Commons\Contracts\Routing\Attribute\Route` (in the `contracts` package). Internal test fixtures migrated; all external consumers should `use Waffle\Commons\Contracts\Routing\Attribute\Route;`.
- README refreshed to document HTTP method filtering, overloading, and the attribute relocation.

### Tests
- `testMatchRequestWithHttpMethodFilteringAndOverloading` — method matching, case-insensitivity, 405 semantics.
- `testHeadRequestMatchesGetRoute` — HEAD/GET fallback.
- `testAllowHeaderIsDeterministicAndAlphabeticallySorted` — `Allow` header content rule.
- `testPcrePatternCacheReusesCompiledPattern` — verifies the compile-once memoization.
- 175 lines added to `RouterTest.php`.

### Dependencies
- `composer.lock` refreshed (PHPUnit, `sebastian/environment`, Symfony polyfills).

## [0.1.0-beta1]

See the umbrella [CHANGELOG](../CHANGELOG.md#010-beta1) for the full Beta-1 narrative — `priority` support, `MatchedRoute` typed return value, and the original `#[Route]` attribute (then in this package) all landed in Beta-1.
