<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Tests\Fixtures\MethodUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\StubUser;
use MonkeysLegion\Resources\Tests\Fixtures\JsonApiUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\ConditionalUserResource;
use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;
use MonkeysLegion\Resources\Tests\Fixtures\HookUserResource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Additional coverage tests for gaps in resources package.
 */
final class CoverageGapTest extends TestCase
{
    private StubUser $user;

    protected function setUp(): void
    {
        $this->user = new StubUser(
            id: 1,
            email: 'alice@example.com',
            name: 'Alice Smith',
        );
    }

    // ── ResourceCollection coverage gaps ───────────────────────

    #[Test]
    public function collection_with_groups_filters_resources(): void
    {
        $collection = HookUserResource::collection([$this->user])
            ->withGroups(['public']);
        $data = $collection->toArray();

        // 'role' is #[Groups(['admin'])] — excluded with 'public' group
        self::assertArrayNotHasKey('role', $data[0]);
    }

    #[Test]
    public function collection_with_message_adds_to_response(): void
    {
        $response = MethodUserResource::collection([$this->user])
            ->withMessage('Listing users')
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Listing users', $body['message']);
    }

    #[Test]
    public function collection_count(): void
    {
        $collection = MethodUserResource::collection([
            $this->user,
            new StubUser(id: 2, email: 'b@t.com', name: 'Bob'),
        ]);

        self::assertSame(2, $collection->count());
    }

    #[Test]
    public function collection_paginate_immutable(): void
    {
        $collection = MethodUserResource::collection([$this->user]);
        $paginated = $collection->paginate(total: 100, page: 1, perPage: 10);

        self::assertNotSame($collection, $paginated);
    }

    #[Test]
    public function collection_pagination_headers(): void
    {
        $response = MethodUserResource::collection([$this->user])
            ->paginate(total: 100, page: 2, perPage: 10)
            ->toResponse();

        self::assertSame('100', $response->getHeaderLine('X-Total-Count'));
        self::assertSame('2', $response->getHeaderLine('X-Page'));
        self::assertSame('10', $response->getHeaderLine('X-Per-Page'));
        self::assertSame('10', $response->getHeaderLine('X-Last-Page'));
    }

    #[Test]
    public function collection_no_meta_when_empty(): void
    {
        $response = MethodUserResource::collection([$this->user])
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('meta', $body);
    }

    #[Test]
    public function collection_with_wrap_changes_key(): void
    {
        $response = MethodUserResource::collection([$this->user])
            ->withWrap('items')
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('items', $body);
        self::assertArrayNotHasKey('data', $body);
    }

    // ── JsonApiCollection coverage gaps ────────────────────────

    #[Test]
    public function json_api_collection_count(): void
    {
        $collection = JsonApiUserResource::collection([
            $this->user,
            new StubUser(id: 2, email: 'b@t.com', name: 'Bob'),
        ]);

        self::assertSame(2, $collection->count());
    }

    #[Test]
    public function json_api_collection_with_includes(): void
    {
        $collection = JsonApiUserResource::collection([$this->user])
            ->withIncludes(['orders']);
        $data = $collection->toArray();

        self::assertArrayHasKey('relationships', $data[0]);
        self::assertArrayHasKey('orders', $data[0]['relationships']);
    }

    #[Test]
    public function json_api_collection_with_empty_includes_preserves_linkage(): void
    {
        $response = JsonApiUserResource::collection([$this->user])
            ->withIncludes([])
            ->toResponse();
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([], $body['included']);
        self::assertSame([], $body['data'][0]['relationships']['orders']['data']);
    }

    #[Test]
    public function json_api_collection_with_wrap_is_noop(): void
    {
        $collection = JsonApiUserResource::collection([$this->user]);
        $wrapped = $collection->withWrap('items');

        // JSON:API mandates 'data', withWrap is a no-op
        self::assertNotSame($collection, $wrapped);
        $response = $wrapped->toResponse();
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('data', $body);
    }

    #[Test]
    public function json_api_collection_with_meta_and_pagination(): void
    {
        $response = JsonApiUserResource::collection([$this->user])
            ->paginate(total: 50, page: 1, perPage: 10)
            ->withMeta(['source' => 'test'])
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('test', $body['meta']['source']);
        self::assertSame(50, $body['meta']['pagination']['total']);
    }

    #[Test]
    public function json_api_collection_pagination_headers(): void
    {
        $response = JsonApiUserResource::collection([$this->user])
            ->paginate(total: 200, page: 3, perPage: 25)
            ->toResponse();

        self::assertSame('200', $response->getHeaderLine('X-Total-Count'));
        self::assertSame('3', $response->getHeaderLine('X-Page'));
    }

    // ── JsonApiResource coverage gaps ──────────────────────────

    #[Test]
    public function json_api_resource_with_message(): void
    {
        $resource = JsonApiUserResource::make($this->user)
            ->withMessage('Found');

        // withMessage returns a clone
        self::assertNotSame(
            JsonApiUserResource::make($this->user),
            $resource,
        );
    }

    #[Test]
    public function json_api_resource_resolve_id_with_get_id(): void
    {
        $entity = new class {
            public function getId(): int { return 99; }
        };

        // Use a minimal JsonApiResource to test
        $resource = new class($entity) extends \MonkeysLegion\Resources\JsonApiResource {
            protected string $type = 'test';
            protected function toAttributes(object $entity): array
            {
                return ['val' => 'x'];
            }
        };

        $data = $resource->toArray();
        self::assertSame('99', $data['id']);
    }

    #[Test]
    public function json_api_resource_resolve_id_fallback(): void
    {
        $entity = new class {}; // no id, no getId

        $resource = new class($entity) extends \MonkeysLegion\Resources\JsonApiResource {
            protected string $type = 'test';
            protected function toAttributes(object $entity): array
            {
                return [];
            }
        };

        $data = $resource->toArray();
        // Fallback uses spl_object_hash
        self::assertNotEmpty($data['id']);
    }

    #[Test]
    public function json_api_resource_no_relationships(): void
    {
        $entity = new \stdClass();
        $entity->id = 1;

        $resource = new class($entity) extends \MonkeysLegion\Resources\JsonApiResource {
            protected string $type = 'items';
            protected function toAttributes(object $entity): array
            {
                return ['id' => $entity->id];
            }
            // No toRelationships override → should be empty
        };

        $data = $resource->toArray();
        self::assertArrayNotHasKey('relationships', $data);
        self::assertArrayNotHasKey('links', $data);
        self::assertArrayNotHasKey('meta', $data);
    }

    #[Test]
    public function json_api_resource_empty_attributes_after_sparse_fields(): void
    {
        $resource = JsonApiUserResource::make($this->user)
            ->withSparseFields(['nonexistent_field']);

        $data = $resource->toArray();
        // All attributes filtered out
        self::assertArrayNotHasKey('attributes', $data);
    }

    // ── JsonResource: isRelationLoaded ─────────────────────────

    #[Test]
    public function json_resource_wrap_property(): void
    {
        $resource = new class($this->user) extends \MonkeysLegion\Resources\JsonResource {
            protected ?string $wrap = 'user';
            protected function toFields(): array
            {
                return ['name' => $this->entity->name];
            }
        };

        $response = $resource->toResponse();
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('user', $body);
        self::assertSame('Alice Smith', $body['user']['name']);
    }

    // ── ResourceSchemaGenerator gaps ───────────────────────────

    #[Test]
    public function schema_generator_merge_without_spec_creates_default(): void
    {
        $gen = new ResourceSchemaGenerator();
        $spec = $gen->mergeIntoSpec([HookUserResource::class]);

        self::assertSame('3.1.0', $spec['openapi']);
        self::assertArrayHasKey('HookUserResource', $spec['components']['schemas']);
    }

    #[Test]
    public function schema_generator_get_openapi_generator_null_by_default(): void
    {
        $gen = new ResourceSchemaGenerator();
        self::assertNull($gen->getOpenApiGenerator());
    }

    #[Test]
    public function schema_generator_api_field_nullable(): void
    {
        // HookUserResource doesn't have nullable fields, but test the path
        $gen = new ResourceSchemaGenerator();
        $schema = $gen->generate(HookUserResource::class);
        $props = (array) $schema['properties'];

        // All our fields are non-nullable strings
        foreach ($props as $prop) {
            self::assertArrayNotHasKey('nullable', $prop);
        }
    }

    // ── JsonResource: #[When] condition ────────────────────────

    #[Test]
    public function when_condition_false_excludes_field(): void
    {
        $resource = ConditionalUserResource::make($this->user);
        $data = $resource->toArray();

        // shouldShowSecret() returns false → secret excluded
        self::assertArrayNotHasKey('secret', $data);
        self::assertArrayHasKey('name', $data);
    }

    #[Test]
    public function when_condition_true_includes_field(): void
    {
        $resource = ConditionalUserResource::make($this->user)
            ->withSecretVisible(true);
        $data = $resource->toArray();

        self::assertSame('top_secret_value', $data['secret']);
    }

    // ── JsonResource: #[WhenLoaded] ───────────────────────────

    #[Test]
    public function when_loaded_excludes_when_relation_not_loaded(): void
    {
        $resource = ConditionalUserResource::make($this->user);
        $data = $resource->toArray();

        // StubUser has no 'orders' property → not loaded → excluded
        self::assertArrayNotHasKey('orderCount', $data);
    }

    #[Test]
    public function when_loaded_includes_when_relation_loaded(): void
    {
        // Entity with orders property initialized
        $entity = new class {
            public int $id = 1;
            public string $name = 'Alice';
            public string $email = 'a@t.com';
            /** @var list<object> */
            public array $orders = [];
        };

        $resource = ConditionalUserResource::make($entity);
        $data = $resource->toArray();

        self::assertSame(0, $data['orderCount']);
    }

    // ── JsonResource: isRelationLoaded with entity method ──────

    #[Test]
    public function is_relation_loaded_delegates_to_entity_method(): void
    {
        $entity = new class {
            public int $id = 1;
            public string $name = 'Test';
            public string $email = 'e@t.com';
            public function isRelationLoaded(string $relation): bool
            {
                return $relation === 'orders';
            }
        };

        $resource = ConditionalUserResource::make($entity);
        $data = $resource->toArray();

        // Entity says 'orders' is loaded → orderCount included
        self::assertArrayHasKey('orderCount', $data);
    }

    // ── JsonApiCollection: withGroups and withMessage ──────────

    #[Test]
    public function json_api_collection_with_groups_noop(): void
    {
        $collection = JsonApiUserResource::collection([$this->user]);
        $withGroups = $collection->withGroups(['admin']);

        // JSON:API collections don't use groups — no-op, but returns clone
        self::assertNotSame($collection, $withGroups);
    }

    #[Test]
    public function json_api_collection_with_message_noop(): void
    {
        $collection = JsonApiUserResource::collection([$this->user]);
        $withMessage = $collection->withMessage('Hello');

        self::assertNotSame($collection, $withMessage);
    }
}
