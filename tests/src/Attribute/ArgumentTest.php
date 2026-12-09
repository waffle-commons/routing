<?php

declare(strict_types=1);

namespace WaffleTests\Commons\Routing\Attribute;

use Waffle\Commons\Routing\Attribute\Argument;
use WaffleTests\Commons\Routing\AbstractTestCase as TestCase;

/** @deprecated since 0.1.0-beta8: tests the deprecated Argument (B15); removed with it in 1.0.0-RC1 */
final class ArgumentTest extends TestCase
{
    public function testConstructorAssignsPropertiesCorrectly(): void
    {
        // --- Test Condition ---
        // Define the parameters for the Argument attribute.
        $classType = 'string';
        $paramName = 'userId';
        $required = true;

        // --- Execution ---
        // Instantiate the Argument attribute.
        $argument = new Argument(classType: $classType, paramName: $paramName, required: $required);

        // --- Assertions ---
        // Verify that the public properties have been assigned correctly.
        static::assertSame($classType, $argument->classType);
        static::assertSame($paramName, $argument->paramName);
        static::assertSame($required, $argument->required);
    }

    public function testConstructorWithDefaultRequiredValue(): void
    {
        // --- Test Condition ---
        $classType = 'int';
        $paramName = 'page';

        // --- Execution ---
        // Instantiate without the 'required' parameter to test its default value.
        $argument = new Argument(classType: $classType, paramName: $paramName);

        // --- Assertions ---
        // The 'required' property should default to true.
        static::assertTrue($argument->required);
    }
}
