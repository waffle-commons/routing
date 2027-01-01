<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Matching;

/**
 * A route path compiled to the PCRE that defines what the route matches.
 *
 * This is the single definition of a route's path semantics: the sequential
 * matcher runs it for every route, and the trie runs it for every route whose
 * path it cannot index segment by segment, so the two cannot disagree.
 *
 *   /users/{id}      → #^/users/(?P<id>[^/]+)$#D     single segment (default)
 *   /files/{id:\d+}  → #^/files/(?P<id>\d+)$#D        custom constraint
 *   /{path:.*}       → #^/(?P<path>.*)$#D             spans '/', catch-all
 *
 * Static text is `preg_quote`d so literal dots and dashes stay literal. The `D`
 * modifier anchors `$` at the very end, so a trailing newline is never ignored.
 * A placeholder constraint containing a literal `}` is unsupported.
 *
 * @internal
 */
final readonly class RoutePattern
{
    /** Default constraint of a placeholder: one non-empty path segment. */
    public const string DEFAULT_CONSTRAINT = '[^/]+';

    /** A `{name}` or `{name:constraint}` placeholder. */
    public const string PLACEHOLDER = '\{([a-zA-Z_]\w*)(?::([^}]+))?\}';

    /**
     * @param non-empty-string $regex
     * @param list<string>     $names capture names, in path order
     */
    private function __construct(
        public string $regex,
        public array $names,
    ) {}

    public static function compile(string $path): self
    {
        $names = [];
        $regex = '';

        $tokens = preg_split(
            '/(\{[a-zA-Z_]\w*(?::[^}]+)?\})/',
            $path,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY,
        );
        foreach ($tokens === false ? [$path] : $tokens as $token) {
            $parts = [];
            if (preg_match('/^' . self::PLACEHOLDER . '$/', $token, $parts) === 1) {
                $name = $parts[1] ?? '';
                $names[] = $name;
                $constraint = $parts[2] ?? '';
                $regex .= '(?P<' . $name . '>' . ($constraint === '' ? self::DEFAULT_CONSTRAINT : $constraint) . ')';
                continue;
            }

            $regex .= preg_quote($token, '#');
        }

        return new self('#^' . $regex . '$#D', $names);
    }

    /**
     * The captured params when the path matches, null otherwise.
     *
     * @return array<string, string>|null
     */
    public function match(string $path): ?array
    {
        $matches = [];
        if (preg_match($this->regex, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($this->names as $name) {
            $params[$name] = $matches[$name] ?? '';
        }

        return $params;
    }
}
