<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonResource;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;

/**
 * Stub resource with conditional fields for testing #[When] and #[WhenLoaded].
 */
final class ConditionalUserResource extends JsonResource
{
    private bool $showSecret = false;

    #[Expose]
    public string $name {
        get => $this->entity->name;
    }

    #[Expose]
    #[When('shouldShowSecret')]
    public string $secret {
        get => 'top_secret_value';
    }

    #[Expose]
    #[WhenLoaded('orders')]
    public int $orderCount {
        get => count($this->entity->orders ?? []);
    }

    public function withSecretVisible(bool $visible = true): static
    {
        $clone = clone $this;
        $clone->showSecret = $visible;
        return $clone;
    }

    protected function shouldShowSecret(): bool
    {
        return $this->showSecret;
    }
}
