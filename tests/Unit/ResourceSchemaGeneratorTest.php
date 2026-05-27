<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;
use MonkeysLegion\Resources\Tests\Fixtures\HookUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\JsonApiUserResource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for OpenAPI schema generation from resource classes.
 */
final class ResourceSchemaGeneratorTest extends TestCase
{
    private ResourceSchemaGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new ResourceSchemaGenerator();
    }

    // ── JsonResource (property-hook) schemas ───────────────────

    #[Test]
    public function generates_schema_for_hook_resource(): void
    {
        $schema = $this->generator->generate(HookUserResource::class);

        self::assertSame('object', $schema['type']);
        self::assertIsObject($schema['properties']);

        $props = (array) $schema['properties'];
        self::assertArrayHasKey('email', $props);
        self::assertArrayHasKey('name', $props);
        self::assertArrayHasKey('displayName', $props);
        self::assertArrayHasKey('avatarUrl', $props);
    }

    #[Test]
    public function excludes_hidden_fields(): void
    {
        $schema = $this->generator->generate(HookUserResource::class);
        $props = (array) $schema['properties'];

        self::assertArrayNotHasKey('password', $props);
    }

    #[Test]
    public function renames_exposed_fields(): void
    {
        $schema = $this->generator->generate(HookUserResource::class);
        $props = (array) $schema['properties'];

        // #[Expose(name: 'created_at')]
        self::assertArrayHasKey('created_at', $props);
        self::assertArrayNotHasKey('createdAt', $props);
    }

    #[Test]
    public function includes_required_fields(): void
    {
        $schema = $this->generator->generate(HookUserResource::class);

        self::assertArrayHasKey('required', $schema);
        self::assertContains('email', $schema['required']);
        self::assertContains('name', $schema['required']);
    }

    #[Test]
    public function infers_type_from_php_property(): void
    {
        $schema = $this->generator->generate(HookUserResource::class);
        $props = (array) $schema['properties'];

        self::assertSame('string', $props['email']['type']);
        self::assertSame('string', $props['name']['type']);
    }

    #[Test]
    public function includes_group_extension(): void
    {
        // HookUserResource doesn't have class-level groups
        // but the generator should handle it gracefully
        $schema = $this->generator->generate(HookUserResource::class);
        // No x-groups expected since class doesn't have #[Groups]
        self::assertArrayNotHasKey('x-groups', $schema);
    }

    // ── JsonApiResource schemas ────────────────────────────────

    #[Test]
    public function generates_json_api_envelope_schema(): void
    {
        $schema = $this->generator->generate(JsonApiUserResource::class);

        self::assertSame('object', $schema['type']);
        self::assertArrayHasKey('data', $schema['properties']);
        self::assertContains('data', $schema['required']);
    }

    #[Test]
    public function json_api_schema_has_type_and_id(): void
    {
        $schema = $this->generator->generate(JsonApiUserResource::class);
        $dataProps = $schema['properties']['data']['properties'];

        self::assertArrayHasKey('type', $dataProps);
        self::assertSame('users', $dataProps['type']['example']);
        self::assertArrayHasKey('id', $dataProps);
    }

    #[Test]
    public function json_api_schema_has_attributes(): void
    {
        $schema = $this->generator->generate(JsonApiUserResource::class);
        $dataProps = $schema['properties']['data']['properties'];

        self::assertArrayHasKey('attributes', $dataProps);
        $attrProps = (array) $dataProps['attributes']['properties'];
        self::assertArrayHasKey('email', $attrProps);
        self::assertArrayHasKey('name', $attrProps);
    }

    #[Test]
    public function json_api_schema_has_relationships(): void
    {
        $schema = $this->generator->generate(JsonApiUserResource::class);
        $dataProps = $schema['properties']['data']['properties'];

        self::assertArrayHasKey('relationships', $dataProps);
        $relProps = (array) $dataProps['relationships']['properties'];
        self::assertArrayHasKey('orders', $relProps);
    }

    // ── Batch generation ───────────────────────────────────────

    #[Test]
    public function generate_all_produces_named_schemas(): void
    {
        $schemas = $this->generator->generateAll([
            HookUserResource::class,
            JsonApiUserResource::class,
        ]);

        self::assertArrayHasKey('HookUserResource', $schemas);
        self::assertArrayHasKey('JsonApiUserResource', $schemas);
    }

    // ── Spec merging ───────────────────────────────────────────

    #[Test]
    public function merge_into_spec_adds_schemas(): void
    {
        $spec = [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Test', 'version' => '1.0.0'],
            'paths' => [],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
            ],
        ];

        $merged = $this->generator->mergeIntoSpec([
            HookUserResource::class,
        ], $spec);

        self::assertArrayHasKey('schemas', $merged['components']);
        self::assertArrayHasKey('HookUserResource', $merged['components']['schemas']);
        // Existing schemes preserved
        self::assertArrayHasKey('securitySchemes', $merged['components']);
    }

    #[Test]
    public function merge_preserves_existing_schemas(): void
    {
        $spec = [
            'components' => [
                'schemas' => [
                    'ExistingSchema' => ['type' => 'object'],
                ],
            ],
        ];

        $merged = $this->generator->mergeIntoSpec([
            HookUserResource::class,
        ], $spec);

        self::assertArrayHasKey('ExistingSchema', $merged['components']['schemas']);
        self::assertArrayHasKey('HookUserResource', $merged['components']['schemas']);
    }
}
