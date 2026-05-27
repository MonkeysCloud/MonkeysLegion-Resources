<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonResource;
use MonkeysLegion\Resources\Attributes\Computed;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\Groups;
use MonkeysLegion\Resources\Attributes\Hidden;

/**
 * Stub resource using PHP 8.4 property hooks.
 */
final class HookUserResource extends JsonResource
{
    #[Expose]
    public string $email {
        get => $this->entity->email;
    }

    #[Expose]
    public string $name {
        get => $this->entity->name;
    }

    #[Expose(name: 'created_at')]
    public string $createdAt {
        get => $this->entity->createdAt->format('c');
    }

    #[Expose]
    #[Groups(['admin'])]
    public string $role {
        get => $this->entity->role;
    }

    #[Computed]
    public string $displayName {
        get => "{$this->entity->name} <{$this->entity->email}>";
    }

    #[Computed]
    public string $avatarUrl {
        get => 'https://gravatar.com/avatar/' . md5($this->entity->email);
    }

    #[Hidden]
    public string $password {
        get => $this->entity->password;
    }
}
