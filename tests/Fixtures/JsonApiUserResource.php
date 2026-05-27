<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonApiResource;

/**
 * Stub JSON:API resource for testing.
 */
final class JsonApiUserResource extends JsonApiResource
{
    protected string $type = 'users';

    protected function toAttributes(object $entity): array
    {
        return [
            'email'      => $entity->email,
            'name'       => $entity->name,
            'role'       => $entity->role,
            'created_at' => $entity->createdAt->format('c'),
        ];
    }

    protected function toRelationships(object $entity): array
    {
        return [
            'orders' => fn() => JsonApiOrderResource::collection(
                $entity->orders ?? [],
            ),
        ];
    }

    protected function toLinks(object $entity): array
    {
        return [
            'self' => "/api/v2/users/{$entity->id}",
        ];
    }

    protected function toResourceMeta(object $entity): array
    {
        return [
            'login_count' => 42,
        ];
    }
}
