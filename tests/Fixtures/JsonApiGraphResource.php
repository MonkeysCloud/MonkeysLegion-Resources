<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonApiResource;

final class JsonApiGraphResource extends JsonApiResource
{
    public function __construct(object $entity)
    {
        parent::__construct($entity);
        $this->type = $entity->type;
    }

    protected function toAttributes(object $entity): array
    {
        return ['name' => $entity->name, 'secret' => 'private'];
    }

    protected function toRelationships(object $entity): array
    {
        return $entity->relationships ?? [];
    }
}
