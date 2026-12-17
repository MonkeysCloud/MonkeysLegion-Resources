<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources;

use Closure;
use InvalidArgumentException;
use LogicException;
use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Resources\Contracts\ResourceCollectionInterface;
use MonkeysLegion\Resources\Contracts\ResourceInterface;
use MonkeysLegion\Resources\Internal\CompoundDocument;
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
 * optionally `toRelationships()`, `toLinks()`, `toResourceMeta()`.
 *
 * @phpstan-consistent-constructor
 */
abstract class JsonApiResource implements ResourceInterface
{
    /** JSON:API resource type (e.g. "users", "orders"). */
    protected string $type = '';

    /** @var array<string, mixed> Additional top-level meta. */
    private array $topMeta = [];

    /** @var array<string, list<string>> Sparse fieldsets keyed by resource type. */
    private array $fieldsets = [];

    /** @var list<string>|null Null means no compound document was requested. */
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
        return $this->withFieldsets([$this->type => $fields] + $this->fieldsets);
    }

    /** @param array<string, list<string>> $fieldsets */
    public function withFieldsets(array $fieldsets): static
    {
        $clone = clone $this;
        $clone->fieldsets = $fieldsets;
        return $clone;
    }

    /**
     * Request a compound document: `?include=roles,orders.items`.
     *
     * @param list<string> $includes
     */
    public function withIncludes(array $includes): static
    {
        CompoundDocument::includePaths($includes);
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
     * Compatibility no-op; JSON:API does not define a top-level message.
     */
    public function withMessage(string $message): static
    {
        return clone $this;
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
     * Return JSON:API resources, collections, identifiers, or empty linkage
     * (null for to-one, [] for to-many). Wrap lazy relations in closures:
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
        return $this->serialize(new CompoundDocument(), $this->fieldsets, $this->includes ?? []);
    }

    /**
     * @internal
     * @return array{type: string, id: string}
     */
    final public function identifier(): array
    {
        return self::normalizeIdentifier(['type' => $this->type, 'id' => $this->resolveId($this->entity)]);
    }

    /**
     * @internal
     * @param array<string, list<string>> $fieldsets
     * @param list<string> $includes
     * @return array<string, mixed>
     */
    final public function serialize(CompoundDocument $document, array $fieldsets, array $includes): array
    {
        $data = $this->identifier();
        $fieldsets += $this->fieldsets;
        $fields = $fieldsets[$this->type] ?? null;
        $allowed = $fields === null ? null : array_fill_keys($fields, true);

        $relationships = $this->toRelationships($this->entity);
        $paths = CompoundDocument::includePaths($includes);
        foreach (array_diff_key($paths, $relationships) as $name => $_) {
            throw new InvalidArgumentException("Unsupported include relationship '{$name}' on '{$this->type}'.");
        }

        $attributes = $allowed === [] ? [] : $this->toAttributes($this->entity);
        unset($attributes['id'], $attributes['type']);
        $attributes = array_diff_key($attributes, $relationships);
        if ($allowed !== null) {
            $attributes = array_intersect_key($attributes, $allowed);
        }
        if ($attributes !== []) {
            $data['attributes'] = array_is_list($attributes) ? (object) $attributes : $attributes;
        }

        foreach ($relationships as $name => $value) {
            if ($name === 'id' || $name === 'type') {
                throw new LogicException("Reserved relationship name '{$name}'.");
            }
            $visible = $allowed === null || isset($allowed[$name]);
            $requested = array_key_exists($name, $paths);
            if (!$visible && !$requested) {
                continue;
            }
            $linkage = self::relationshipLinkage(
                $value instanceof Closure ? $value() : $value,
                $document,
                $fieldsets,
                $requested ? $paths[$name] : null,
            );
            if ($visible) {
                $data['relationships'][$name] = ['data' => $linkage];
            }
        }
        if (isset($data['relationships']) && array_is_list($data['relationships'])) {
            $data['relationships'] = (object) $data['relationships'];
        }

        // Links
        $links = $this->toLinks($this->entity);
        if ($links !== []) {
            $data['links'] = $links;
        }

        // Per-resource meta
        $resourceMeta = $this->toResourceMeta($this->entity);
        if ($resourceMeta !== []) {
            $data['meta'] = array_is_list($resourceMeta) ? (object) $resourceMeta : $resourceMeta;
        }

        return $data;
    }

    /**
     * @param array<string, list<string>> $fieldsets
     * @param list<string>|null $paths
     * @return array<string, mixed>|list<array<string, mixed>>|null
     */
    private static function relationshipLinkage(mixed $value, CompoundDocument $document, array $fieldsets, ?array $paths): ?array
    {
        if ($value instanceof JsonApiResource) {
            if ($paths === null) {
                return $value->identifier();
            }
            $data = $value->serialize($document, $fieldsets, $paths);
            $document->addIncluded($data);
            return ['type' => $data['type'], 'id' => $data['id']];
        }
        if ($value instanceof JsonApiCollection) {
            return array_map(
                static fn (JsonApiResource $resource): array => self::relationshipLinkage(
                    $resource,
                    $document,
                    $paths === null ? $fieldsets : $fieldsets + $value->fieldsetsFor($resource),
                    $paths,
                ),
                $value->items(),
            );
        }
        if ($value === null || $value === []) {
            return $value;
        }
        if ($paths !== null) {
            throw new InvalidArgumentException('Requested includes must be backed by JSON:API resources.');
        }
        if ($value instanceof ResourceCollectionInterface || $value instanceof ResourceInterface) {
            $value = $value->toArray();
        }
        return is_array($value) && array_is_list($value)
            ? array_map(self::normalizeIdentifier(...), $value)
            : self::normalizeIdentifier($value);
    }

    /** @return array{type: string, id: string} */
    private static function normalizeIdentifier(mixed $value): array
    {
        if (!is_array($value)
            || !is_string($value['type'] ?? null) || $value['type'] === ''
            || !is_string($value['id'] ?? null) || $value['id'] === '') {
            throw new LogicException('JSON:API resource identifiers require non-empty string type and id members.');
        }
        return ['type' => $value['type'], 'id' => $value['id']];
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $document = new CompoundDocument();
        $data = $this->serialize($document, $this->fieldsets, $this->includes ?? []);
        $document->addPrimary($data);
        $envelope = ['data' => $data];
        if ($this->includes !== null) {
            $envelope['included'] = $document->included();
        }
        if ($this->topMeta !== []) {
            $envelope['meta'] = (object) $this->topMeta;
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
