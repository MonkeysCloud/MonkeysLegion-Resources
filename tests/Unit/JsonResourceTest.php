<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Tests\Fixtures\HookUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\MethodUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\StubUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for JsonResource (both property-hook and method-based modes).
 */
final class JsonResourceTest extends TestCase
{
    private StubUser $user;

    protected function setUp(): void
    {
        $this->user = new StubUser(
            id: 1,
            email: 'alice@example.com',
            name: 'Alice Smith',
            password: 'super_secret_hash',
            role: 'admin',
        );
    }

    // ── Property Hook Mode ─────────────────────────────────────

    #[Test]
    public function hook_resource_includes_exposed_fields(): void
    {
        $resource = HookUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('alice@example.com', $data['email']);
        self::assertSame('Alice Smith', $data['name']);
    }

    #[Test]
    public function hook_resource_renames_exposed_field(): void
    {
        $resource = HookUserResource::make($this->user);
        $data = $resource->toArray();

        // #[Expose(name: 'created_at')]
        self::assertArrayHasKey('created_at', $data);
        self::assertStringStartsWith('2026-01-15', $data['created_at']);
    }

    #[Test]
    public function hook_resource_includes_computed_fields(): void
    {
        $resource = HookUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('Alice Smith <alice@example.com>', $data['displayName']);
        self::assertStringStartsWith('https://gravatar.com/avatar/', $data['avatarUrl']);
    }

    #[Test]
    public function hook_resource_excludes_hidden_fields(): void
    {
        $resource = HookUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertArrayNotHasKey('password', $data);
    }

    #[Test]
    public function hook_resource_groups_filter_by_default_includes_all(): void
    {
        // No active groups → include all fields regardless of group annotation
        $resource = HookUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertArrayHasKey('role', $data);
        self::assertSame('admin', $data['role']);
    }

    #[Test]
    public function hook_resource_groups_filter_excludes_non_matching(): void
    {
        $resource = HookUserResource::make($this->user)
            ->withGroups(['public']);
        $data = $resource->toArray();

        // 'role' is #[Groups(['admin'])] — should be excluded when group is 'public'
        self::assertArrayNotHasKey('role', $data);
    }

    #[Test]
    public function hook_resource_groups_filter_includes_matching(): void
    {
        $resource = HookUserResource::make($this->user)
            ->withGroups(['admin']);
        $data = $resource->toArray();

        self::assertArrayHasKey('role', $data);
        self::assertSame('admin', $data['role']);
    }

    // ── Method Mode ────────────────────────────────────────────

    #[Test]
    public function method_resource_returns_fields(): void
    {
        $resource = MethodUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertSame('alice@example.com', $data['email']);
        self::assertSame('Alice Smith', $data['name']);
        self::assertStringStartsWith('2026-01-15', $data['created_at']);
        self::assertSame('Alice Smith <alice@example.com>', $data['display_name']);
    }

    #[Test]
    public function method_resource_does_not_include_password(): void
    {
        $resource = MethodUserResource::make($this->user);
        $data = $resource->toArray();

        self::assertArrayNotHasKey('password', $data);
    }

    // ── Additional Data ────────────────────────────────────────

    #[Test]
    public function with_additional_merges_extra_data(): void
    {
        $resource = MethodUserResource::make($this->user)
            ->withAdditional(['token' => 'abc123']);
        $data = $resource->toArray();

        self::assertSame('abc123', $data['token']);
    }

    // ── Response ───────────────────────────────────────────────

    #[Test]
    public function to_response_returns_json_response(): void
    {
        $resource = MethodUserResource::make($this->user);
        $response = $resource->toResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(
            'application/json',
            $response->getHeaderLine('Content-Type'),
        );

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('alice@example.com', $body['email']);
    }

    #[Test]
    public function to_response_with_status(): void
    {
        $resource = MethodUserResource::make($this->user);
        $response = $resource->toResponse(status: 201);

        self::assertSame(201, $response->getStatusCode());
    }

    #[Test]
    public function to_response_with_message_uses_envelope(): void
    {
        $resource = MethodUserResource::make($this->user)
            ->withMessage('User created');
        $response = $resource->toResponse(status: 201);

        self::assertSame(201, $response->getStatusCode());

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('User created', $body['message']);
        self::assertArrayHasKey('data', $body);
    }

    // ── Collection ─────────────────────────────────────────────

    #[Test]
    public function collection_transforms_multiple_entities(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'Alice'),
            new StubUser(id: 2, email: 'b@test.com', name: 'Bob'),
        ];

        $collection = MethodUserResource::collection($users);
        $data = $collection->toArray();

        self::assertCount(2, $data);
        self::assertSame('a@test.com', $data[0]['email']);
        self::assertSame('b@test.com', $data[1]['email']);
    }

    #[Test]
    public function collection_with_pagination(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'Alice'),
        ];

        $response = MethodUserResource::collection($users)
            ->paginate(total: 150, page: 3, perPage: 25)
            ->toResponse();

        self::assertSame('150', $response->getHeaderLine('X-Total-Count'));
        self::assertSame('3', $response->getHeaderLine('X-Page'));
        self::assertSame('25', $response->getHeaderLine('X-Per-Page'));
        self::assertSame('6', $response->getHeaderLine('X-Last-Page'));

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('meta', $body);
        self::assertSame(150, $body['meta']['pagination']['total']);
        self::assertTrue($body['meta']['pagination']['has_more']);
    }

    #[Test]
    public function collection_with_meta(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'Alice'),
        ];

        $response = MethodUserResource::collection($users)
            ->withMeta(['source' => 'api_v2'])
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('api_v2', $body['meta']['source']);
    }

    #[Test]
    public function collection_without_wrap(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@test.com', name: 'Alice'),
        ];

        $response = MethodUserResource::collection($users)
            ->withWrap(null)
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        // Without wrapping, response is the raw array
        self::assertIsArray($body);
        self::assertArrayHasKey(0, $body);
    }

    // ── Entity Access ──────────────────────────────────────────

    #[Test]
    public function get_entity_returns_wrapped_object(): void
    {
        $resource = MethodUserResource::make($this->user);
        self::assertSame($this->user, $resource->getEntity());
    }

    // ── Immutability ───────────────────────────────────────────

    #[Test]
    public function with_groups_returns_new_instance(): void
    {
        $resource = HookUserResource::make($this->user);
        $withGroups = $resource->withGroups(['admin']);

        self::assertNotSame($resource, $withGroups);
    }

    #[Test]
    public function with_additional_returns_new_instance(): void
    {
        $resource = MethodUserResource::make($this->user);
        $withExtra = $resource->withAdditional(['key' => 'val']);

        self::assertNotSame($resource, $withExtra);
    }

    #[Test]
    public function with_message_returns_new_instance(): void
    {
        $resource = MethodUserResource::make($this->user);
        $withMsg = $resource->withMessage('Test');

        self::assertNotSame($resource, $withMsg);
    }
}
