<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;
use MonkeysLegion\Resources\Tests\Fixtures\AnnotatedUserResource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for #[ApiField] attribute-driven OpenAPI schema generation.
 */
final class ApiFieldSchemaTest extends TestCase
{
    private ResourceSchemaGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new ResourceSchemaGenerator();
    }

    #[Test]
    public function api_field_type_overrides_inference(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertSame('string', $props['email']['type']);
        self::assertSame('integer', $props['userId']['type']);
    }

    #[Test]
    public function api_field_format_is_included(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertSame('email', $props['email']['format']);
    }

    #[Test]
    public function api_field_description_is_included(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertSame('User email address', $props['email']['description']);
        self::assertSame('Full name', $props['name']['description']);
    }

    #[Test]
    public function api_field_example_is_included(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertSame('user@example.com', $props['email']['example']);
    }

    #[Test]
    public function api_field_nullable_is_included(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertTrue($props['bio']['nullable']);
        // Non-nullable fields should not have 'nullable' key
        self::assertArrayNotHasKey('nullable', $props['email']);
    }

    #[Test]
    public function api_field_deprecated_is_included(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertTrue($props['username']['deprecated']);
    }

    #[Test]
    public function nullable_fields_not_in_required(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);

        self::assertNotContains('bio', $schema['required']);
    }

    #[Test]
    public function non_nullable_fields_in_required(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);

        self::assertContains('email', $schema['required']);
        self::assertContains('name', $schema['required']);
        self::assertContains('userId', $schema['required']);
    }

    #[Test]
    public function class_groups_added_as_extension(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);

        self::assertArrayHasKey('x-groups', $schema);
        self::assertSame(['default'], $schema['x-groups']);
    }

    #[Test]
    public function computed_fields_included_in_schema(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertArrayHasKey('avatar', $props);
        self::assertSame('Avatar URL', $props['avatar']['description']);
    }

    #[Test]
    public function hidden_fields_excluded(): void
    {
        $schema = $this->generator->generate(AnnotatedUserResource::class);
        $props = (array) $schema['properties'];

        self::assertArrayNotHasKey('password', $props);
    }
}
