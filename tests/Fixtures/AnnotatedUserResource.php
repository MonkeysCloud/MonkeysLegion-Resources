<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

use MonkeysLegion\Resources\JsonResource;
use MonkeysLegion\Resources\Attributes\ApiField;
use MonkeysLegion\Resources\Attributes\Computed;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\Groups;
use MonkeysLegion\Resources\Attributes\Hidden;

/**
 * Resource with full #[ApiField] annotations for OpenAPI testing.
 */
#[Groups(['default'])]
final class AnnotatedUserResource extends JsonResource
{
    #[Expose]
    #[ApiField(type: 'string', format: 'email', description: 'User email address', example: 'user@example.com')]
    public string $email {
        get => $this->entity->email;
    }

    #[Expose]
    #[ApiField(type: 'string', description: 'Full name')]
    public string $name {
        get => $this->entity->name;
    }

    #[Expose]
    #[ApiField(type: 'integer', description: 'User ID')]
    public int $userId {
        get => $this->entity->id;
    }

    #[Expose]
    #[ApiField(type: 'string', nullable: true, description: 'Bio text')]
    public ?string $bio {
        get => null;
    }

    #[Expose]
    #[ApiField(type: 'string', deprecated: true, description: 'Legacy username')]
    public string $username {
        get => $this->entity->name;
    }

    #[Computed]
    #[ApiField(type: 'string', description: 'Avatar URL')]
    public string $avatar {
        get => 'https://gravatar.com/avatar/' . md5($this->entity->email);
    }

    #[Hidden]
    public string $password {
        get => $this->entity->password;
    }
}
