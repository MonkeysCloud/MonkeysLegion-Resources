<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonApiResource;

/**
 * Stub JSON:API order resource for relationship testing.
 */
final class JsonApiOrderResource extends JsonApiResource
{
    protected string $type = 'orders';

    protected function toAttributes(object $entity): array
    {
        return [
            'total'      => $entity->total,
            'status'     => $entity->status,
            'created_at' => $entity->createdAt->format('c'),
        ];
    }

    protected function toLinks(object $entity): array
    {
        return [
            'self' => "/api/v2/orders/{$entity->id}",
        ];
    }
}
