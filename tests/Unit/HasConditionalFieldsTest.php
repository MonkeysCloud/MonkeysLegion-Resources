<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Concerns\HasConditionalFields;
use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests for HasConditionalFields trait — evaluateWhenCondition and evaluateWhenLoaded.
 */
final class HasConditionalFieldsTest extends TestCase
{
    #[Test]
    public function when_condition_true_includes_field(): void
    {
        $obj = new ConditionalFieldsHost();
        $ref = new ReflectionProperty($obj, 'adminField');

        // isAdmin() returns true → field included
        self::assertTrue($obj->exposeWhen($ref));
    }

    #[Test]
    public function when_condition_false_excludes_field(): void
    {
        $obj = new ConditionalFieldsHost(isAdminResult: false);
        $ref = new ReflectionProperty($obj, 'adminField');

        self::assertFalse($obj->exposeWhen($ref));
    }

    #[Test]
    public function when_condition_nonexistent_method_returns_true(): void
    {
        $obj = new ConditionalFieldsHost();
        $ref = new ReflectionProperty($obj, 'missingMethodField');

        // Method 'nonExistentMethod' doesn't exist → defaults to true
        self::assertTrue($obj->exposeWhen($ref));
    }

    #[Test]
    public function when_no_attribute_returns_true(): void
    {
        $obj = new ConditionalFieldsHost();
        $ref = new ReflectionProperty($obj, 'plainField');

        self::assertTrue($obj->exposeWhen($ref));
    }

    #[Test]
    public function when_loaded_loaded_returns_true(): void
    {
        $obj = new ConditionalFieldsHost(loadedRelations: ['orders']);
        $ref = new ReflectionProperty($obj, 'ordersField');

        self::assertTrue($obj->exposeLoaded($ref));
    }

    #[Test]
    public function when_loaded_not_loaded_returns_false(): void
    {
        $obj = new ConditionalFieldsHost(loadedRelations: []);
        $ref = new ReflectionProperty($obj, 'ordersField');

        self::assertFalse($obj->exposeLoaded($ref));
    }

    #[Test]
    public function when_loaded_no_attribute_returns_true(): void
    {
        $obj = new ConditionalFieldsHost();
        $ref = new ReflectionProperty($obj, 'plainField');

        self::assertTrue($obj->exposeLoaded($ref));
    }
}

/**
 * Test host class using the HasConditionalFields trait.
 * @internal
 */
final class ConditionalFieldsHost
{
    use HasConditionalFields;

    #[When('isAdmin')]
    public string $adminField = 'admin_data';

    #[When('nonExistentMethod')]
    public string $missingMethodField = 'fallback';

    #[WhenLoaded('orders')]
    public string $ordersField = 'orders_data';

    public string $plainField = 'plain';

    /** @param list<string> $loadedRelations */
    public function __construct(
        private readonly bool $isAdminResult = true,
        private readonly array $loadedRelations = [],
    ) {}

    public function isAdmin(): bool
    {
        return $this->isAdminResult;
    }

    protected function isRelationLoaded(string $relation): bool
    {
        return in_array($relation, $this->loadedRelations, true);
    }

    public function exposeWhen(ReflectionProperty $prop): bool
    {
        return $this->evaluateWhenCondition($prop);
    }

    public function exposeLoaded(ReflectionProperty $prop): bool
    {
        return $this->evaluateWhenLoaded($prop);
    }
}
