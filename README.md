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
| **JSON:API documents** | Resource linkage, compound documents, and error responses |
| **Attribute-driven** | `#[Expose]`, `#[Hidden]`, `#[Groups]`, `#[Computed]`, `#[When]`, `#[WhenLoaded]` |
| **Sparse fieldsets** | `?fields[users]=name,email` |
| **Includes** | `?include=roles,orders` |
| **Pagination** | Offset metadata, compatibility headers, and optional JSON:API navigation links |
| **OpenAPI generation** | `#[ApiField]` → OpenAPI 3.1 schemas via `monkeyslegion-openapi` |
| **Serializer bridge** | Optional delegation to `monkeyslegion-serializer` |
| **CLI generator** | `php ml make:resource UserResource --json-api` |

## Quick Start

### Property-Hook Style (PHP 8.4)

```php
<?php
declare(strict_types=1);

namespace App\Resource;

use MonkeysLegion\Resources\JsonResource;
use MonkeysLegion\Resources\Attributes\{Expose, Hidden, Computed, Groups, When, WhenLoaded, ApiField};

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

    #[Expose]
    #[When('isAdmin')]
    public string $secretField {
        get => $this->entity->secret;
    }

    #[Expose]
    #[WhenLoaded('orders')]
    public int $orderCount {
        get => count($this->entity->orders);
    }

    #[Hidden]
    public string $password {
        get => $this->entity->password;
    }

    protected function isAdmin(): bool
    {
        return $this->entity->role === 'admin';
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

// Collection with groups, message, and meta
return UserResource::collection($users)
    ->withGroups(['admin'])
    ->withMessage('Admin listing')
    ->withMeta(['source' => 'api_v2'])
    ->toResponse();

// Serialization groups
return UserResource::make($user)
    ->withGroups(['admin'])
    ->toResponse();

// JSON:API sparse fieldsets
return UserResource::make($user)
    ->withSparseFields(['name', 'email'])
    ->toResponse();

// JSON:API compound document (UserResource is the JSON:API example above)
return UserResource::make($user)
    ->withFieldsets(['users' => ['name', 'roles'], 'roles' => ['label']])
    ->withIncludes(['roles'])
    ->toResponse();

// Custom wrapper key
return UserResource::collection($users)
    ->withWrap('items')
    ->toResponse();
```

## JSON:API Responses

- `withSparseFields(['name', 'orders'])` selects attributes **and** relationships on the primary type. `withFieldsets(['users' => ['name'], 'orders' => []])` applies by type throughout the document. An omitted type is unrestricted; an empty list retains identifiers but no fields.
- `withIncludes(['orders.items'])` puts both orders and their items into top-level `included`, once per `(type, id)` pair. Relationships contain only linkage, not embedded resource bodies. `withIncludes([])` produces `included: []` without hiding linkage; omitting `withIncludes()` omits the `included` member. If a fieldset removes a relationship explicitly requested for inclusion, the related resource is still included, as allowed by JSON:API's sparse-fieldset exception to full linkage.
- Pass decoded field names and include paths, not raw query strings. Return `JsonApiResource` or `JsonApiCollection` from relationships that support inclusion; identifiers alone are suitable for linkage only. Use closures for expensive relationships. Controllers should validate request parameters and authorize paths before serialization (especially for empty pages or null/empty intermediate relationships, where traversal cannot validate a path). An unsupported path encountered during traversal raises `InvalidArgumentException`; controllers can return a 400 `JsonApiError` with `source: ['parameter' => 'include']`.
- On resources and collections, `toArray()` returns primary data only. Use `toResponse()` for the document envelope and its top-level `included` member.

For already-sliced collections, `paginate(total: 150, page: 3, perPage: 25, url: $requestUri)` preserves the existing metadata and count headers and adds `self`, `first`, `last`, `prev`, and `next` links. Pass the request URI as a string; the links preserve other query parameters and replace `page[number]` and `page[size]`. Unavailable `prev`/`next` links are null. Omit the URL for metadata and headers only.

Use `JsonApiError` (not a success resource) to return errors:

```php
use MonkeysLegion\Resources\JsonApiError;

return (new JsonApiError(
    status: 422,
    title: 'Invalid email',
    code: 'invalid_email',
    source: ['pointer' => '/data/attributes/email'],
))->toResponse();
```

Use `JsonApiError::response($errors, status: 422)` for several errors. The response contains `errors` and optional top-level `meta`, never `data`, and uses `application/vnd.api+json`. Individual error statuses are strings in the document.

### Upgrading from 1.1 to 2.0

The conformance changes are wire-format breaking. Move reads of embedded relationship objects to top-level `included`, correlate them by `type` and `id`, and use fieldsets instead of includes to hide relationship members. Define resource attributes and relationships using the base class hooks rather than overriding `toArray()` to change the response document. Pagination now rejects negative totals and nonpositive page numbers or sizes. Plain `JsonResource` response formatting is unchanged.

## OpenAPI Schema Generation

```php
use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;
use MonkeysLegion\OpenApi\OpenApiGenerator;

// Standalone (no injected generator)
$generator = new ResourceSchemaGenerator();
$schema = $generator->generate(UserResource::class);

// With OpenApiGenerator (reads base spec)
$generator = new ResourceSchemaGenerator($openApiGenerator);

// Merge resource schemas into a full OpenAPI spec
$spec = $generator->mergeIntoSpec([
    UserResource::class,
    OrderResource::class,
]);
// Returns a full OpenAPI 3.1 array with components.schemas populated
```

## Serializer Bridge

```php
use MonkeysLegion\Resources\Bridge\SerializerBridge;
use MonkeysLegion\Serializer\Serializer;

$bridge = new SerializerBridge(Serializer::create());

// Normalize an entity using the serializer
$data = $bridge->normalize($user);
$data = $bridge->normalizeCollection($users, groups: ['public']);
$json = $bridge->toJson($user, groups: ['api']);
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
| `#[WhenLoaded(relation)]` | Property | Include only if relation is loaded on entity |
| `#[ApiField(...)]` | Property | OpenAPI type, format, description, example |

## Collection Interface

Both `ResourceCollection` and `JsonApiCollection` implement `ResourceCollectionInterface`:

```php
interface ResourceCollectionInterface
{
    public function toArray(): array;
    public function paginate(int $total, int $page, int $perPage): static;
    public function withMeta(array $meta): static;
    public function withWrap(?string $wrap): static;
    public function withGroups(array $groups): static;
    public function withMessage(string $message): static;
    public function count(): int;
    public function toResponse(int $status = 200): ResponseInterface;
}
```

## Dependencies

| Package | Required | Purpose |
|---|---|---|
| `monkeyscloud/monkeyslegion-http` | ✅ | PSR-7 `JsonResponse` |
| `monkeyscloud/monkeyslegion-di` | ✅ | Dependency injection |
| `monkeyscloud/monkeyslegion-pagination` | ✅ | Pagination integration |
| `monkeyscloud/monkeyslegion-openapi` | ✅ | OpenAPI schema generation |
| `monkeyscloud/monkeyslegion-serializer` | 💡 Suggested | Advanced normalization via `SerializerBridge` |
| `monkeyscloud/monkeyslegion-cli` | 💡 Suggested | `make:resource` CLI command |

## License

MIT © MonkeysCloud Team
