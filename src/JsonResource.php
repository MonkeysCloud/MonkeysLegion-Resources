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
use MonkeysLegion\Resources\Attributes\Computed;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\Groups;
use MonkeysLegion\Resources\Attributes\Hidden;
use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;
use MonkeysLegion\Resources\Contracts\ResourceCollectionInterface;
use MonkeysLegion\Resources\Contracts\ResourceInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use ReflectionProperty;

/**
 * Base API resource with dual-mode support.
 *
 * Mode 1 — Property hooks (PHP 8.4 native):
 *   Subclass defines public properties with `#[Expose]` / `#[Computed]`
 *   attributes and `get` hooks that read from `$this->entity`.
 *
 * Mode 2 — Method-based (classic):
 *   Subclass overrides `toFields()` to return an associative array.
 *
 * Both modes can coexist — method fields are merged after hook fields.
 *
 * @phpstan-consistent-constructor
 */
abstract class JsonResource implements ResourceInterface
{
    /** @var array<string, mixed> Additional data merged into the output. */
    private array $additionalData = [];

    private ?string $message = null;

    /** @var list<string> Active serialization groups. */
    private array $activeGroups = [];

    /** @var string|null Custom wrapper key (default: no wrap). */
    protected ?string $wrap = null;

    public function __construct(
        protected readonly object $entity,
    ) {}

    // ── Factories ──────────────────────────────────────────────

    public static function make(object $entity): static
    {
        return new static($entity);
    }

    public static function collection(iterable $entities): ResourceCollectionInterface
    {
        return new ResourceCollection(static::class, $entities);
    }

    // ── Configuration ──────────────────────────────────────────

    /**
     * Set active serialization groups for this resource.
     *
     * @param list<string> $groups
     */
    public function withGroups(array $groups): static
    {
        $clone = clone $this;
        $clone->activeGroups = $groups;
        return $clone;
    }

    /**
     * Merge additional data into the resource output.
     *
     * @param array<string, mixed> $data
     */
    public function withAdditional(array $data): static
    {
        $clone = clone $this;
        $clone->additionalData = array_merge($clone->additionalData, $data);
        return $clone;
    }

    /**
     * Set a message for the response envelope.
     */
    public function withMessage(string $message): static
    {
        $clone = clone $this;
        $clone->message = $message;
        return $clone;
    }

    // ── Serialization ──────────────────────────────────────────

    /**
     * Transform the resource to an array.
     *
     * Merges property-hook fields with method-based fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $fields = $this->resolveHookFields();
        $methodFields = $this->toFields();

        // Method fields override hook fields on conflict
        $merged = array_merge($fields, $methodFields, $this->additionalData);

        return $merged;
    }

    /**
     * Override this method to define fields using the classic approach.
     *
     * @return array<string, mixed>
     */
    protected function toFields(): array
    {
        return [];
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $data = $this->toArray();

        if ($this->wrap !== null) {
            $data = [$this->wrap => $data];
        }

        $response = new JsonResponse($data, $status);

        if ($this->message !== null) {
            $response = $response->withEnvelope(message: $this->message);
        }

        return $response;
    }

    // ── Hook-based field resolution ────────────────────────────

    /**
     * Read `#[Expose]`, `#[Hidden]`, `#[Computed]`, `#[Groups]`,
     * `#[When]`, and `#[WhenLoaded]` attributes from subclass properties.
     *
     * @return array<string, mixed>
     */
    private function resolveHookFields(): array
    {
        $ref = new ReflectionClass($this);
        $fields = [];

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            // Skip properties declared on the base class
            if ($prop->getDeclaringClass()->getName() === self::class) {
                continue;
            }

            // Skip if #[Hidden]
            if ($prop->getAttributes(Hidden::class) !== []) {
                continue;
            }

            // Resolve #[Groups] — skip if active groups don't overlap
            $groupAttrs = $prop->getAttributes(Groups::class);
            if ($groupAttrs !== [] && $this->activeGroups !== []) {
                /** @var Groups $groups */
                $groups = $groupAttrs[0]->newInstance();
                if (array_intersect($groups->groups, $this->activeGroups) === []) {
                    continue;
                }
            }

            // Resolve #[When] — skip if condition method returns false
            $whenAttrs = $prop->getAttributes(When::class);
            if ($whenAttrs !== []) {
                /** @var When $when */
                $when = $whenAttrs[0]->newInstance();
                if (method_exists($this, $when->condition) && !$this->{$when->condition}()) {
                    continue;
                }
            }

            // Resolve #[WhenLoaded] — skip if relation is not loaded
            $whenLoadedAttrs = $prop->getAttributes(WhenLoaded::class);
            if ($whenLoadedAttrs !== []) {
                /** @var WhenLoaded $whenLoaded */
                $whenLoaded = $whenLoadedAttrs[0]->newInstance();
                if (!$this->isRelationLoaded($whenLoaded->relation)) {
                    continue;
                }
            }

            // Determine the output key
            $key = $prop->getName();
            $exposeAttrs = $prop->getAttributes(Expose::class);
            if ($exposeAttrs !== []) {
                /** @var Expose $expose */
                $expose = $exposeAttrs[0]->newInstance();
                if ($expose->name !== null) {
                    $key = $expose->name;
                }
            }

            // Must have #[Expose] or #[Computed] to be included (opt-in)
            $isExposed = $exposeAttrs !== [];
            $isComputed = $prop->getAttributes(Computed::class) !== [];
            if (!$isExposed && !$isComputed) {
                continue;
            }

            // Read value — works with property hooks
            $fields[$key] = $prop->getValue($this);
        }

        return $fields;
    }

    /**
     * Check if a relation is loaded on the entity.
     *
     * Supports entities with `isRelationLoaded()` or `isset()` check.
     */
    protected function isRelationLoaded(string $relation): bool
    {
        if (method_exists($this->entity, 'isRelationLoaded')) {
            return $this->entity->isRelationLoaded($relation);
        }

        // Fallback: check if the property is initialized and not null
        if (property_exists($this->entity, $relation)) {
            $ref = new ReflectionProperty($this->entity, $relation);
            return $ref->isInitialized($this->entity);
        }

        return false;
    }

    /**
     * Get the underlying entity.
     */
    public function getEntity(): object
    {
        return $this->entity;
    }
}
