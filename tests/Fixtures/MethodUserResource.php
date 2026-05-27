<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonResource;

/**
 * Stub resource using the classic method-based approach.
 */
final class MethodUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    protected function toFields(): array
    {
        return [
            'email'        => $this->entity->email,
            'name'         => $this->entity->name,
            'created_at'   => $this->entity->createdAt->format('c'),
            'display_name' => "{$this->entity->name} <{$this->entity->email}>",
        ];
    }
}
