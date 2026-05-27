<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Attributes\ApiField;
use MonkeysLegion\Resources\Attributes\Computed;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\Groups;
use MonkeysLegion\Resources\Attributes\Hidden;
use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for all resource attributes.
 */
final class AttributeTest extends TestCase
{
    #[Test]
    public function expose_defaults_to_no_name(): void
    {
        $attr = new Expose();
        self::assertNull($attr->name);
    }

    #[Test]
    public function expose_with_custom_name(): void
    {
        $attr = new Expose(name: 'custom_field');
        self::assertSame('custom_field', $attr->name);
    }

    #[Test]
    public function hidden_is_marker_attribute(): void
    {
        $attr = new Hidden();
        self::assertInstanceOf(Hidden::class, $attr);
    }

    #[Test]
    public function groups_stores_group_list(): void
    {
        $attr = new Groups(['public', 'admin']);
        self::assertSame(['public', 'admin'], $attr->groups);
    }

    #[Test]
    public function computed_is_marker_attribute(): void
    {
        $attr = new Computed();
        self::assertInstanceOf(Computed::class, $attr);
    }

    #[Test]
    public function when_stores_condition_name(): void
    {
        $attr = new When(condition: 'isAdmin');
        self::assertSame('isAdmin', $attr->condition);
    }

    #[Test]
    public function when_loaded_stores_relation(): void
    {
        $attr = new WhenLoaded(relation: 'orders');
        self::assertSame('orders', $attr->relation);
    }

    #[Test]
    public function api_field_defaults(): void
    {
        $attr = new ApiField();
        self::assertNull($attr->type);
        self::assertNull($attr->format);
        self::assertNull($attr->description);
        self::assertNull($attr->example);
        self::assertFalse($attr->nullable);
        self::assertFalse($attr->deprecated);
    }

    #[Test]
    public function api_field_with_all_params(): void
    {
        $attr = new ApiField(
            type: 'string',
            format: 'email',
            description: 'User email address',
            example: 'user@example.com',
            nullable: true,
            deprecated: true,
        );

        self::assertSame('string', $attr->type);
        self::assertSame('email', $attr->format);
        self::assertSame('User email address', $attr->description);
        self::assertSame('user@example.com', $attr->example);
        self::assertTrue($attr->nullable);
        self::assertTrue($attr->deprecated);
    }
}
