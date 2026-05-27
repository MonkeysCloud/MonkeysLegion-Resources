# MonkeysLegion Resources

**API Resources & Transformers for MonkeysLegion** — PHP 8.4 property hooks, JSON:API spec, attribute-driven field control, pagination, and OpenAPI schema generation.

[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-blue)](https://php.net)
[![License: MIT](https://img.shields.io/badge/License-MIT-green)](LICENSE)

## Installation

```bash
composer require monkeyscloud/monkeyslegion-resources
```

## Features

| Feature | Description |
|---|---|
| **Dual-mode resources** | PHP 8.4 property hooks _and_ classic method-based |
| **JSON:API compliance** | Full `{type, id, attributes, relationships, links, meta}` envelope |
| **Attribute-driven** | `#[Expose]`, `#[Hidden]`, `#[Groups]`, `#[Computed]`, `#[When]`, `#[WhenLoaded]` |
| **Sparse fieldsets** | `?fields[users]=name,email` |
| **Includes** | `?include=roles,orders` |
| **Pagination** | Offset pagination with headers + meta |
| **OpenAPI generation** | `#[ApiField]` → OpenAPI 3.1 schemas |
| **Serializer bridge** | Optional delegation to `monkeyslegion-serializer` |
| **CLI generator** | `php ml make:resource UserResource --json-api` |

## Quick Start

### Property-Hook Style (PHP 8.4)

```php
<?php
declare(strict_types=1);

namespace App\Resource;

use MonkeysLegion\Resources\JsonResource;
use MonkeysLegion\Resources\Attributes\{Expose, Hidden, Computed, Groups, ApiField};

final class UserResource extends JsonResource
{
    #[Expose]
    #[ApiField(type: 'string', format: 'email')]
    public string $email {
        get => $this->entity->email;
    }

    #[Expose]
    public string $name {
        get => $this->entity->name;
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

    #[Hidden]
    public string $password {
        get => $this->entity->password;
    }
}
```

### Method-Based Style (Classic)

```php
final class UserResource extends JsonResource
{
    protected function toFields(): array
    {
        return [
            'email'        => $this->entity->email,
            'name'         => $this->entity->name,
            'display_name' => "{$this->entity->name} <{$this->entity->email}>",
        ];
    }
}
```

### JSON:API Resource

```php
final class UserResource extends JsonApiResource
{
    protected string $type = 'users';

    protected function toAttributes(object $entity): array
    {
        return [
            'email'      => $entity->email,
            'name'       => $entity->name,
            'created_at' => $entity->createdAt->format('c'),
        ];
    }

    protected function toRelationships(object $entity): array
    {
        return [
            'roles'  => RoleResource::collection($entity->roles),
            'orders' => fn() => OrderResource::collection($entity->orders),
        ];
    }

    protected function toLinks(object $entity): array
    {
        return ['self' => "/api/v2/users/{$entity->id}"];
    }
}
```

## Controller Usage

```php
// Single resource
return UserResource::make($user)->toResponse();

// With status
return UserResource::make($user)->toResponse(status: 201);

// With message envelope
return UserResource::make($user)
    ->withMessage('User created')
    ->toResponse(status: 201);

// Collection
return UserResource::collection($users)->toResponse();

// Collection with pagination
return UserResource::collection($users)
    ->paginate(total: 150, page: 3, perPage: 25)
    ->toResponse();

// Serialization groups
return UserResource::make($user)
    ->withGroups(['admin'])
    ->toResponse();

// JSON:API sparse fieldsets
return UserResource::make($user)
    ->withSparseFields(['name', 'email'])
    ->toResponse();
```

## OpenAPI Schema Generation

```php
use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;

$generator = new ResourceSchemaGenerator();

// Generate a single schema
$schema = $generator->generate(UserResource::class);

// Generate multiple and merge into an existing spec
$spec = $openApiGenerator->toArray();
$spec = $generator->mergeIntoSpec($spec, [
    UserResource::class,
    OrderResource::class,
]);
```

## Serializer Bridge

```php
use MonkeysLegion\Resources\Bridge\SerializerBridge;
use MonkeysLegion\Serializer\Serializer;

$bridge = new SerializerBridge(Serializer::create());

// Normalize an entity using the serializer
$data = $bridge->normalize($user);
$data = $bridge->normalizeCollection($users, groups: ['public']);
```

## CLI Generator

```bash
# Basic resource (property-hook style)
php ml make:resource UserResource

# With entity auto-introspection
php ml make:resource UserResource --entity=User

# JSON:API variant
php ml make:resource UserResource --json-api

# With collection class
php ml make:resource UserResource --collection
```

## Attributes Reference

| Attribute | Target | Description |
|---|---|---|
| `#[Expose(name?)]` | Property | Include field in output, optionally rename |
| `#[Hidden]` | Property | Exclude field from output |
| `#[Groups(['...'])]` | Property / Class | Serialization groups |
| `#[Computed]` | Property | Virtual field (no backing entity prop) |
| `#[When(condition)]` | Property | Include only if method returns true |
| `#[WhenLoaded(relation)]` | Property | Include only if relation is loaded |
| `#[ApiField(...)]` | Property | OpenAPI type, format, description, example |

## License

MIT © MonkeysCloud Team
