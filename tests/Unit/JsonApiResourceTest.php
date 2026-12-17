<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Tests\Fixtures\JsonApiOrderResource;
use MonkeysLegion\Resources\Tests\Fixtures\JsonApiUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\StubOrder;
use MonkeysLegion\Resources\Tests\Fixtures\StubUser;
use MonkeysLegion\Resources\Tests\Fixtures\StubUserWithOrders;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for JsonApiResource (JSON:API spec compliance).
 */
final class JsonApiResourceTest extends TestCase
{
    private StubUser $user;

    protected function setUp(): void
    {
        $this->user = new StubUser(
            id: 42,
            email: 'bob@example.com',
            name: 'Bob Jones',
            role: 'editor',
        );
    }

    // ── Structure ──────────────────────────────────────────────

    #[Test]
    public function produces_valid_json_api_structure(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('users', $data['type']);
        self::assertSame('42', $data['id']);
        self::assertArrayHasKey('attributes', $data);
        self::assertArrayHasKey('links', $data);
        self::assertArrayHasKey('meta', $data);
    }

    #[Test]
    public function attributes_contain_entity_fields(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('bob@example.com', $data['attributes']['email']);
        self::assertSame('Bob Jones', $data['attributes']['name']);
        self::assertSame('editor', $data['attributes']['role']);
    }

    #[Test]
    public function links_contain_self_reference(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('/api/v2/users/42', $data['links']['self']);
    }

    #[Test]
    public function resource_meta_is_included(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame(42, $data['meta']['login_count']);
    }

    // ── Relationships ──────────────────────────────────────────

    #[Test]
    public function lazy_relationships_are_resolved(): void
    {
        $orders = [
            new StubOrder(id: 1, userId: 42, total: 99.99),
            new StubOrder(id: 2, userId: 42, total: 149.00),
        ];

        $userWithOrders = new StubUserWithOrders(
            id: 42,
            email: 'bob@example.com',
            name: 'Bob Jones',
            orders: $orders,
        );

        $resource = JsonApiUserResource::make($userWithOrders);
        $data = $resource->toArray();

        self::assertArrayHasKey('relationships', $data);
        self::assertArrayHasKey('orders', $data['relationships']);
        self::assertCount(2, $data['relationships']['orders']['data']);
    }

    // ── Sparse Fieldsets ───────────────────────────────────────

    #[Test]
    public function sparse_fieldsets_filter_attributes(): void
    {
        $resource = JsonApiUserResource::make($this->user)
            ->withSparseFields(['name', 'email']);
        $data = $resource->toArray();

        self::assertArrayHasKey('name', $data['attributes']);
        self::assertArrayHasKey('email', $data['attributes']);
        self::assertArrayNotHasKey('role', $data['attributes']);
        self::assertArrayNotHasKey('created_at', $data['attributes']);
    }

    // ── Includes ───────────────────────────────────────────────

    #[Test]
    public function includes_create_a_compound_document(): void
    {
        $userWithOrders = new StubUserWithOrders(
            id: 42,
            email: 'bob@example.com',
            name: 'Bob Jones',
            orders: [new StubOrder(id: 1, userId: 42, total: 50.0)],
        );

        $response = JsonApiUserResource::make($userWithOrders)
            ->withIncludes(['orders'])
            ->toResponse();
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([['type' => 'orders', 'id' => '1']], $body['data']['relationships']['orders']['data']);
        self::assertSame(50.0, (float) $body['included'][0]['attributes']['total']);
    }

    #[Test]
    public function unsupported_includes_are_rejected(): void
    {
        $userWithOrders = new StubUserWithOrders(
            id: 42,
            email: 'bob@example.com',
            name: 'Bob Jones',
            orders: [new StubOrder(id: 1, userId: 42, total: 50.0)],
        );

        $this->expectException(\InvalidArgumentException::class);
        JsonApiUserResource::make($userWithOrders)
            ->withIncludes(['nonexistent'])
            ->toResponse();
    }

    // ── Response ───────────────────────────────────────────────

    #[Test]
    public function response_has_json_api_content_type(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $response = $resource->toResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(
            'application/vnd.api+json',
            $response->getHeaderLine('Content-Type'),
        );
    }

    #[Test]
    public function response_envelope_wraps_in_data(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $response = $resource->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('data', $body);
        self::assertSame('users', $body['data']['type']);
    }

    #[Test]
    public function response_with_custom_status(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $response = $resource->toResponse(status: 201);

        self::assertSame(201, $response->getStatusCode());
    }

    #[Test]
    public function response_with_top_level_meta(): void
    {
        $resource = JsonApiUserResource::make($this->user)
            ->withMeta(['version' => '2.0', 'server' => 'ml-api']);
        $response = $resource->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('2.0', $body['meta']['version']);
        self::assertSame('ml-api', $body['meta']['server']);
    }

    // ── Collection ─────────────────────────────────────────────

    #[Test]
    public function collection_produces_json_api_array(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'A'),
            new StubUser(id: 2, email: 'b@test.com', name: 'B'),
        ];

        $collection = JsonApiUserResource::collection($users);
        $data = $collection->toArray();

        self::assertCount(2, $data);
        self::assertSame('users', $data[0]['type']);
        self::assertSame('1', $data[0]['id']);
        self::assertSame('users', $data[1]['type']);
        self::assertSame('2', $data[1]['id']);
    }

    #[Test]
    public function collection_response_has_json_api_content_type(): void
    {
        $users = [new StubUser(id: 1, email: 'a@test.com', name: 'A')];

        $response = JsonApiUserResource::collection($users)->toResponse();

        self::assertStringContainsString(
            'application/vnd.api+json',
            $response->getHeaderLine('Content-Type'),
        );
    }

    #[Test]
    public function collection_with_pagination(): void
    {
        $users = [new StubUser(id: 1, email: 'a@test.com', name: 'A')];

        $response = JsonApiUserResource::collection($users)
            ->paginate(total: 100, page: 2, perPage: 10)
            ->toResponse();

        self::assertSame('100', $response->getHeaderLine('X-Total-Count'));

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(100, $body['meta']['pagination']['total']);
        self::assertSame(10, $body['meta']['pagination']['last_page']);
        self::assertTrue($body['meta']['pagination']['has_more']);
    }

    #[Test]
    public function collection_with_sparse_fields(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'A'),
        ];

        $collection = JsonApiUserResource::collection($users)
            ->withSparseFields(['name']);
        $data = $collection->toArray();

        self::assertArrayHasKey('name', $data[0]['attributes']);
        self::assertArrayNotHasKey('email', $data[0]['attributes']);
    }

    // ── Order Resource ─────────────────────────────────────────

    #[Test]
    public function order_resource_produces_correct_type(): void
    {
        $order = new StubOrder(id: 10, userId: 42, total: 299.50);
        $resource = JsonApiOrderResource::make($order);
        $data = $resource->toArray();

        self::assertSame('orders', $data['type']);
        self::assertSame('10', $data['id']);
        self::assertSame(299.50, $data['attributes']['total']);
        self::assertSame('pending', $data['attributes']['status']);
        self::assertSame('/api/v2/orders/10', $data['links']['self']);
    }

    // ── Immutability ───────────────────────────────────────────

    #[Test]
    public function with_sparse_fields_returns_new_instance(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $filtered = $resource->withSparseFields(['name']);

        self::assertNotSame($resource, $filtered);
    }

    #[Test]
    public function with_includes_returns_new_instance(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $included = $resource->withIncludes(['orders']);

        self::assertNotSame($resource, $included);
    }

    #[Test]
    public function with_meta_returns_new_instance(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        $withMeta = $resource->withMeta(['key' => 'val']);

        self::assertNotSame($resource, $withMeta);
    }

    #[Test]
    public function get_entity_returns_wrapped_object(): void
    {
        $resource = JsonApiUserResource::make($this->user);
        self::assertSame($this->user, $resource->getEntity());
    }
}
