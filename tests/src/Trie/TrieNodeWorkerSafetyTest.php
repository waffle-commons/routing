<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Trie;

use IgorPhp\IgorBundle\Attribute\WorkerSafe;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use Waffle\Commons\Routing\Trie\TrieNode;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;

/**
 * The trie node's worker-safety exception is declared once, on the class, with
 * the reason that covers every build-time field.
 */
#[CoversClass(TrieNode::class)]
final class TrieNodeWorkerSafetyTest extends TestCase
{
    public function testWorkerSafetyIsDeclaredOnceOnTheClass(): void
    {
        $class = new ReflectionClass(TrieNode::class);

        $attributes = $class->getAttributes(WorkerSafe::class);
        static::assertCount(1, $attributes);
        static::assertSame('boot-time', $attributes[0]?->newInstance()->scope);

        foreach ($class->getProperties() as $property) {
            static::assertSame([], $property->getAttributes(WorkerSafe::class), $property->getName());
        }
    }
}
