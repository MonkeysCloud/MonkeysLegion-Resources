<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources;

use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Resources\Contracts\ResourceCollectionInterface;
use MonkeysLegion\Resources\Contracts\ResourceInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * JSON:API-compliant resource base class.
 *
 * Produces output conforming to https://jsonapi.org/format/:
 * ```json
 * {
 *   "data": {
 *     "type": "users",
 *     "id": "42",
 *     "attributes": { ... },
 *     "relationships": { ... },
 *     "links": { ... },
 *     "meta": { ... }
 *   }
 * }
 * ```
 *
 * Subclasses define `$type` and override `toAttributes()`,
 * optionally `toRelationships()`, `toLinks()`, `toMeta()`.
 */
abstract class JsonApiResource implements ResourceInterface
{
    /** JSON:API resource type (e.g. "users", "orders"). */
    protected string $type = '';

    /** @var array<string, mixed> Additional top-level meta. */
    private array $topMeta = [];

    private ?string $message = null;

    /** @var list<string>|null Sparse fieldsets: only include these attribute keys. */
    private ?array $sparseFields = null;

    /** @var list<string>|null Include only these relationship keys. */
    private ?array $includes = null;

    public function __construct(
        protected readonly object $entity,
    ) {}

    // ── Factories ──────────────────────────────────────────────

    public static function make(object $entity): static
    {
        return new static($entity);
    }

    public static function collection(iterable $entities): JsonApiCollection
    {
        return new JsonApiCollection(static::class, $entities);
    }

    // ── Configuration ──────────────────────────────────────────

    /**
     * Apply sparse fieldsets: `?fields[users]=name,email`
     *
     * @param list<string> $fields
     */
    public function withSparseFields(array $fields): static
    {
        $clone = clone $this;
        $clone->sparseFields = $fields;
        return $clone;
    }

    /**
     * Apply includes: `?include=roles,orders`
     *
     * @param list<string> $includes
     */
    public function withIncludes(array $includes): static
    {
        $clone = clone $this;
        $clone->includes = $includes;
        return $clone;
    }

    /**
     * Add top-level meta to the response.
     *
     * @param array<string, mixed> $meta
     */
    public function withMeta(array $meta): static
    {
        $clone = clone $this;
        $clone->topMeta = array_merge($clone->topMeta, $meta);
        return $clone;
    }

    /**
     * Set a message for the response.
     */
    public function withMessage(string $message): static
    {
        $clone = clone $this;
        $clone->message = $message;
        return $clone;
    }

    // ── Abstract / Override ────────────────────────────────────

    /**
     * Define the resource attributes.
     *
     * @return array<string, mixed>
     */
    abstract protected function toAttributes(object $entity): array;

    /**
     * Define the resource relationships.
     *
     * Lazy relations can be wrapped in closures:
     * ```php
     * 'orders' => fn() => OrderResource::collection($entity->orders),
     * ```
     *
     * @return array<string, mixed>
     */
    protected function toRelationships(object $entity): array
    {
        return [];
    }

    /**
     * Define the resource links.
     *
     * @return array<string, string>
     */
    protected function toLinks(object $entity): array
    {
        return [];
    }

    /**
     * Define per-resource meta.
     *
     * @return array<string, mixed>
     */
    protected function toResourceMeta(object $entity): array
    {
        return [];
    }

    /**
     * Resolve the resource ID from the entity.
     */
    protected function resolveId(object $entity): string
    {
        if (property_exists($entity, 'id')) {
            return (string) $entity->id;
        }

        if (method_exists($entity, 'getId')) {
            return (string) $entity->getId();
        }

        return spl_object_hash($entity);
    }

    // ── Serialization ──────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type,
            'id'   => $this->resolveId($this->entity),
        ];

        // Attributes — apply sparse fieldsets
        $attributes = $this->toAttributes($this->entity);
        if ($this->sparseFields !== null) {
            $attributes = array_intersect_key(
                $attributes,
                array_flip($this->sparseFields),
            );
        }
        if ($attributes !== []) {
            $data['attributes'] = $attributes;
        }

        // Relationships — apply includes filter and resolve lazy
        $relationships = $this->toRelationships($this->entity);
        if ($this->includes !== null) {
            $relationships = array_intersect_key(
                $relationships,
                array_flip($this->includes),
            );
        }
        $resolvedRelationships = [];
        foreach ($relationships as $name => $value) {
            // Resolve lazy closures
            if ($value instanceof \Closure) {
                $value = $value();
            }

            // Convert ResourceCollectionInterface / ResourceInterface to array
            if ($value instanceof ResourceCollectionInterface) {
                $resolvedRelationships[$name] = ['data' => $value->toArray()];
            } elseif ($value instanceof ResourceInterface) {
                $resolvedRelationships[$name] = ['data' => $value->toArray()];
            } else {
                $resolvedRelationships[$name] = ['data' => $value];
            }
        }
        if ($resolvedRelationships !== []) {
            $data['relationships'] = $resolvedRelationships;
        }

        // Links
        $links = $this->toLinks($this->entity);
        if ($links !== []) {
            $data['links'] = $links;
        }

        // Per-resource meta
        $resourceMeta = $this->toResourceMeta($this->entity);
        if ($resourceMeta !== []) {
            $data['meta'] = $resourceMeta;
        }

        return $data;
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $envelope = ['data' => $this->toArray()];

        if ($this->topMeta !== []) {
            $envelope['meta'] = $this->topMeta;
        }

        $response = new JsonResponse($envelope, $status);
        $response = $response->withHeader('Content-Type', 'application/vnd.api+json');

        return $response;
    }

    /**
     * Get the underlying entity.
     */
    public function getEntity(): object
    {
        return $this->entity;
    }
}
