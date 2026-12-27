<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Trie;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedExceptionInterface;
use Waffle\Commons\Contracts\Routing\MatchedRoute;
use Waffle\Commons\Routing\Matching\RoutePattern;
use Waffle\Commons\Routing\Matching\RouteSelector;
use Waffle\Commons\Routing\Router;
use Waffle\Commons\Routing\Trie\RouteTrie;
use Waffle\Commons\Routing\Trie\SegmentPlaceholder;
use Waffle\Commons\Routing\Trie\TrieNode;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;
use WaffleTests\Commons\Routing\Helper\RouteSeeder;

/**
 * One matching behaviour: the sequential matcher (routes seeded without a boot)
 * and the trie (what production runs after boot()) must give the same route,
 * the same params and the same 404/405 outcome for every probe, including
 * non-canonical paths, sibling constraints, constraints with a literal slash,
 * placeholders inside a segment and spanning constraints.
 */
#[CoversClass(Router::class)]
#[CoversClass(RouteTrie::class)]
#[CoversClass(TrieNode::class)]
#[CoversClass(RoutePattern::class)]
#[CoversClass(RouteSelector::class)]
#[CoversClass(SegmentPlaceholder::class)]
final class MatcherParityTest extends TestCase
{
    /**
     * @return list<MatchedRoute>
     */
    private static function routeSet(bool $withCatchAll): array
    {
        $routes = [
            self::route('/', 'home', ['GET']),
            self::route('/users', 'users_list', ['GET']),
            self::route('/users', 'users_create', ['POST']),
            self::route('/users/{id}', 'users_show', ['GET']),
            self::route('/users/{id:\d+}/edit', 'users_edit', ['GET']),
            self::route('/users/{id}/x', 'users_x', ['GET']),
            self::route('/v/{ver:v\d+/\d+}', 'version', ['GET']),
            self::route('/files/report-{id}.pdf', 'report', ['GET']),
            self::route('/assets/{p:.*}', 'assets', ['GET']),
            self::route('/blobs/{p:.+}', 'blobs', ['GET']),
            self::route('/tags/{tag:[a-z]+}', 'tag_lower', ['GET']),
            self::route('/tags/{slug}', 'tag_any', ['GET'], -10),
            self::route('/lang/{code:en|fr}', 'lang', ['GET']),
            self::route('/opt/{n:\d*}/end', 'opt', ['GET']),
            self::route('/hex/{h:[a-f0-9]{2,4}}', 'hex', ['GET']),
            self::route('/any', 'any', []),
            self::route('/years/2024', 'year', ['GET']),
            self::route('/neg/{n:[^x]+}', 'negated', ['GET']),
            self::route('/grp/{g:(a|b)c}', 'group', ['GET']),
            self::route('/ncg/{g:(?:a|b)c}', 'non_capturing', ['GET']),
            self::route('/pc/acc/{id:a(*ACCEPT)}/y', 'verb_accept', ['GET']),
            self::route('/pc/fail/{id:a(*F)|\w+}', 'verb_fail', ['GET']),
            self::route('/pc/skip/{id:a(*SKIP)(*F)|\w+}', 'verb_skip', ['GET']),
            self::route('/pc/sub/{a:(b)}/{id:(?1)}', 'subroutine', ['GET']),
            self::route('/pc/self/{id:(a)(?1)}', 'subroutine_self', ['GET']),
            self::route('/pc/rel/{id:(a)(?-1)}', 'subroutine_relative', ['GET']),
            self::route('/pc/fwd/{a:(?2)}/{b:.*}', 'subroutine_forward', ['GET']),
            self::route('/pc/named/{a:(?<n>b)}/{id:(?&n)}', 'subroutine_named', ['GET']),
            self::route('/pc/behind/{id:(?<=/)a}', 'lookbehind', ['GET']),
            self::route('/pc/ahead/{id:a(?!/)}/z', 'lookahead', ['GET']),
            self::route('/pc/cond/{a:(x)?}/{id:(?(2)y|z)}', 'conditional', ['GET']),
        ];

        if ($withCatchAll) {
            $routes[] = self::route('/{path:.*}', 'catchall', [], -1000);
        }

        usort($routes, static fn(MatchedRoute $a, MatchedRoute $b): int => $b->priority <=> $a->priority);

        return $routes;
    }

    /**
     * @param list<string> $methods
     * @param non-falsy-string $path
     * @param non-falsy-string $name
     */
    private static function route(string $path, string $name, array $methods, int $priority = 0): MatchedRoute
    {
        return new MatchedRoute(
            className: 'App\\Controller\\Fixture',
            method: 'handle',
            arguments: [],
            path: $path,
            name: $name,
            priority: $priority,
            methods: $methods,
        );
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function probes(): array
    {
        return [
            ['GET',    '/'],
            ['GET',    '//'],
            ['GET',    ''],
            ['GET',    '/users'],
            ['GET',    '/users/'],
            ['GET',    '//users'],
            ['GET',    '/users//'],
            ['PUT',    '/users'],
            ['PUT',    '/users/'],
            ['HEAD',   '/users'],
            ['',       '/users'],
            ['GET',    "/users\n"],
            ['GET',    '/users/42'],
            ['GET',    '/users/42/'],
            ['GET',    '/users/abc'],
            ['POST',   '/users/42'],
            ['GET',    '/users/42/edit'],
            ['GET',    '/users/abc/edit'],
            ['GET',    '/users/42/edit/'],
            ['GET',    '/users//edit'],
            ['GET',    '/users//x'],
            ['GET',    '/users/42/x'],
            ['GET',    '/users/42//x'],
            ['GET',    '/v/v1/2'],
            ['GET',    '/v/v1'],
            ['GET',    '/v/v1/2/'],
            ['DELETE', '/v/v1/2'],
            ['GET',    '/files/report-7.pdf'],
            ['GET',    '/files/report-.pdf'],
            ['GET',    '/files/report-7xpdf'],
            ['GET',    '/files/report-a/b.pdf'],
            ['GET',    '/assets'],
            ['GET',    '/assets/'],
            ['GET',    '/assets/a/b'],
            ['GET',    '/assets//a'],
            ['GET',    '/blobs'],
            ['GET',    '/blobs/'],
            ['GET',    '/blobs/a/b'],
            ['GET',    '/tags/abc'],
            ['GET',    '/tags/ABC'],
            ['GET',    '/tags/'],
            ['GET',    '/lang/en'],
            ['GET',    '/lang/de'],
            ['GET',    '/opt//end'],
            ['GET',    '/opt/3/end'],
            ['GET',    '/opt/x/end'],
            ['GET',    '/hex/af'],
            ['GET',    '/hex/afafaf'],
            ['DELETE', '/any'],
            ['DELETE', '/any/'],
            ['GET',    '/years/2024'],
            ['GET',    '/years/2025'],
            ['GET',    '/neg/a'],
            ['GET',    '/neg/a/b'],
            ['GET',    '/grp/ac'],
            ['GET',    '/grp/bc'],
            ['GET',    '/ncg/ac'],
            ['GET',    '/ncg/cc'],
            ['GET',    '/pc/acc/a'],
            ['GET',    '/pc/acc/abc'],
            ['GET',    '/pc/acc/a/y'],
            ['GET',    '/pc/acc/azz/q'],
            ['GET',    '/pc/acc/a/zz'],
            ['GET',    '/pc/fail/a'],
            ['GET',    '/pc/fail/ab'],
            ['GET',    '/pc/skip/a'],
            ['GET',    '/pc/skip/ab'],
            ['GET',    '/pc/sub/b/b'],
            ['GET',    '/pc/sub/b/c'],
            ['GET',    '/pc/self/aa'],
            ['GET',    '/pc/self/a'],
            ['GET',    '/pc/rel/aa'],
            ['GET',    '/pc/fwd/p/q/r'],
            ['GET',    '/pc/fwd/p'],
            ['GET',    '/pc/named/b/b'],
            ['GET',    '/pc/behind/a'],
            ['GET',    '/pc/ahead/a/z'],
            ['GET',    '/pc/cond/x/y'],
            ['GET',    '/pc/cond/x/z'],
            ['GET',    '/pc/cond//z'],
            ['GET',    '/pc/cond//y'],
            ['HEAD',   '/pc/sub/b/b'],
            ['POST',   '/pc/acc/a/y'],
            ['GET',    '/nope'],
            ['GET',    '/nope/deep/path'],
        ];
    }

    /**
     * @return iterable<string, array{0: bool, 1: string, 2: string}>
     */
    public static function probeProvider(): iterable
    {
        foreach ([false, true] as $withCatchAll) {
            foreach (self::probes() as [$method, $path]) {
                $label = sprintf('%s %s %s', $withCatchAll ? 'catch-all' : 'plain', $method, json_encode($path));
                yield $label => [$withCatchAll, $method, $path];
            }
        }
    }

    #[DataProvider('probeProvider')]
    public function testTrieAndSequentialMatcherAgree(bool $withCatchAll, string $method, string $path): void
    {
        $routes = self::routeSet($withCatchAll);

        $sequential = $this->sequential($routes, $method, $path);
        $trie = RouteTrie::build($routes);

        static::assertSame(
            $sequential,
            $this->viaTrie($trie, $method, $path),
            'trie diverges from the sequential matcher',
        );
        static::assertSame(
            $sequential,
            $this->viaTrie(RouteTrie::fromArray($trie->toArray()), $method, $path),
            'the rehydrated trie diverges from the sequential matcher',
        );
    }

    /**
     * The outcomes the declared routes promise, spelled out so parity cannot be
     * reached by both matchers drifting the same way.
     */
    public function testDeclaredBehaviour(): void
    {
        $routes = self::routeSet(false);
        $trie = RouteTrie::build($routes);

        static::assertSame('404', $this->viaTrie($trie, 'GET', '/users/'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', '//users'));
        static::assertSame('404', $this->viaTrie($trie, 'PUT', '/users/'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', '/users/abc/edit'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', '/users//x'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', '/blobs/'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', '/assets'));
        static::assertSame('404', $this->viaTrie($trie, 'GET', "/users\n"));
        static::assertSame($this->encode('version', ['ver' => 'v1/2']), $this->viaTrie($trie, 'GET', '/v/v1/2'));
        static::assertSame($this->encode('report', ['id' => '7']), $this->viaTrie($trie, 'GET', '/files/report-7.pdf'));
        static::assertSame($this->encode('users_edit', ['id' => '42']), $this->viaTrie($trie, 'GET', '/users/42/edit'));
        static::assertSame($this->encode('assets', ['p' => '']), $this->viaTrie($trie, 'GET', '/assets/'));
        static::assertSame('405:GET,HEAD,OPTIONS,POST', $this->viaTrie($trie, 'PUT', '/users'));
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function constraintProvider(): iterable
    {
        yield 'digits' => ['\\d+', true];
        yield 'group' => ['(a|b)c', true];
        yield 'non-capturing group' => ['(?:a|b)c', true];
        yield 'optional group' => ['(a)?b', true];
        yield 'accept verb' => ['a(*ACCEPT)', false];
        yield 'fail verb' => ['a(*F)|b', false];
        yield 'skip verb' => ['a(*SKIP)b', false];
        yield 'numbered subroutine' => ['(?1)', false];
        yield 'relative subroutine' => ['(a)(?-1)', false];
        yield 'forward subroutine' => ['(?+1)(a)', false];
        yield 'recursion' => ['a(?R)?', false];
        yield 'named subroutine' => ['(?&n)', false];
        yield 'named group' => ['(?<n>a)', false];
        yield 'lookahead' => ['a(?=b)', false];
        yield 'negative lookahead' => ['a(?!b)', false];
        yield 'lookbehind' => ['(?<=a)b', false];
        yield 'conditional' => ['(?(1)a|b)', false];
        yield 'inline flag' => ['(?i)ab', false];
    }

    #[DataProvider('constraintProvider')]
    public function testConstraintsWithGroupsUseTheFullPattern(string $constraint, bool $indexed): void
    {
        static::assertSame($indexed, SegmentPlaceholder::parse('{id:' . $constraint . '}') !== null);
    }

    /**
     * @param list<MatchedRoute> $routes
     */
    private function sequential(array $routes, string $method, string $path): string
    {
        $router = RouteSeeder::seed(new Router(directory: false), $routes);

        $uri = $this->createStub(UriInterface::class);
        $uri->method('getPath')->willReturn($path);
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getUri')->willReturn($uri);
        $request->method('getMethod')->willReturn($method);

        try {
            return $this->describe($router->matchRequest($request));
        } catch (MethodNotAllowedExceptionInterface $e) {
            return '405:' . implode(',', $e->getAllowedMethods());
        }
    }

    private function viaTrie(RouteTrie $trie, string $method, string $path): string
    {
        try {
            return $this->describe($trie->match($method, $path));
        } catch (MethodNotAllowedExceptionInterface $e) {
            return '405:' . implode(',', $e->getAllowedMethods());
        }
    }

    private function describe(?MatchedRoute $route): string
    {
        return $route === null ? '404' : $route->name . ' ' . json_encode($route->params, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string> $params
     */
    private function encode(string $name, array $params): string
    {
        return $name . ' ' . json_encode($params, JSON_THROW_ON_ERROR);
    }
}
