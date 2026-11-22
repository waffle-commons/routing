<?php

declare(strict_types=1);

namespace Waffle\Commons\Routing\Trie;

use Waffle\Commons\Routing\Matching\RoutePattern;

/**
 * A route path segment that is exactly one placeholder whose constraint cannot
 * match a `/`: the only kind of placeholder the trie indexes as a dynamic edge.
 *
 * For such a segment, matching the request segment by segment is exactly what
 * the route's {@see RoutePattern} does, because the capture can never reach
 * across a separator. Every other placeholder (inside a segment, spanning
 * segments, or a constraint this class cannot prove segment-local) is left to
 * the route's compiled pattern.
 *
 * @internal
 */
final readonly class SegmentPlaceholder
{
    /**
     * One token of a constraint that provably never matches a `/`: a literal
     * letter, digit, `_` or `-`; `\d`, `\w` or an escaped `.`/`_`/`-`; a
     * non-negated class of those (ranges between letters or digits only); a
     * quantifier; a plain or non-capturing group; an alternation.
     */
    private const string SAFE_TOKEN =
        '/\G(?:[A-Za-z0-9_-]|\\\\[dw._-]'
            . '|\[(?!\^)-?(?:[A-Za-z0-9]-[A-Za-z0-9]|[A-Za-z0-9_.]|\\\\[dw._-])+-?\]'
            . '|[+*?]|\{\d+(?:,\d*)?\}|\((?:\?:|(?![?*]))|\)|\|)/';

    private function __construct(
        public string $name,
        public ?string $constraint,
    ) {}

    /**
     * The placeholder a route path segment holds, or null when the segment is
     * not exactly one segment-local placeholder.
     */
    public static function parse(string $segment): ?self
    {
        $parts = [];
        if (preg_match('/^' . RoutePattern::PLACEHOLDER . '$/', $segment, $parts) !== 1) {
            return null;
        }

        $constraint = $parts[2] ?? '';
        if ($constraint === '') {
            return new self($parts[1] ?? '', null);
        }

        return self::isSegmentLocal($constraint) ? new self($parts[1] ?? '', $constraint) : null;
    }

    /**
     * Whether one request segment satisfies the constraint, as the route's
     * compiled pattern would test it (the default constraint is one non-empty
     * segment).
     */
    public function accepts(string $segment): bool
    {
        if ($this->constraint === null) {
            return $segment !== '';
        }

        return preg_match('#^(?:' . $this->constraint . ')$#D', $segment) === 1;
    }

    private static function isSegmentLocal(string $constraint): bool
    {
        $depth = 0;
        $offset = 0;
        $length = strlen($constraint);
        while ($offset < $length) {
            $token = [];
            if (preg_match(self::SAFE_TOKEN, $constraint, $token, 0, $offset) !== 1) {
                return false;
            }

            $text = $token[0] ?? '';
            if (str_starts_with($text, '(')) {
                $depth++;
            } elseif ($text === ')') {
                $depth--;
                if ($depth < 0) {
                    return false;
                }
            }

            $offset += strlen($text);
        }

        return $depth === 0;
    }
}
