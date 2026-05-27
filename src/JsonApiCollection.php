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
use Psr\Http\Message\ResponseInterface;

/**
 * JSON:API-compliant collection wrapper.
 *
 * Produces output conforming to:
 * ```json
 * {
 *   "data": [
 *     { "type": "users", "id": "1", "attributes": { ... } },
 *     ...
 *   ],
 *   "meta": { "pagination": { ... } }
 * }
 * ```
 */
final class JsonApiCollection implements ResourceCollectionInterface
{
    /** @var list<JsonApiResource> */
    private array $resources = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    /** @var array{total: int, page: int, per_page: int, last_page: int, has_more: bool}|null */
    private ?array $pagination = null;

    /** @var list<string>|null */
    private ?array $sparseFields = null;

    /** @var list<string>|null */
    private ?array $includes = null;

    /**
     * @param class-string<JsonApiResource> $resourceClass
     * @param iterable<object>              $entities
     */
    public function __construct(
        private readonly string $resourceClass,
        iterable $entities,
    ) {
        foreach ($entities as $entity) {
            $this->resources[] = $this->resourceClass::make($entity);
        }
    }

    // ── Configuration ──────────────────────────────────────────

    public function paginate(int $total, int $page, int $perPage): static
    {
        $clone = clone $this;
        $lastPage = (int) ceil($total / max(1, $perPage));
        $clone->pagination = [
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => $lastPage,
            'has_more'  => $page < $lastPage,
        ];
        return $clone;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function withMeta(array $meta): static
    {
        $clone = clone $this;
        $clone->meta = array_merge($clone->meta, $meta);
        return $clone;
    }

    /**
     * Apply sparse fieldsets to all resources.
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
     * Apply includes filter to all resources.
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
     * Set the wrapper key (JSON:API always uses 'data' by spec).
     *
     * Passing null disables the top-level wrapper.
     */
    public function withWrap(?string $wrap): static
    {
        // JSON:API spec mandates 'data' — this is a no-op by design
        // but satisfies the interface contract.
        return clone $this;
    }

    /**
     * Set active serialization groups.
     *
     * JSON:API resources don't use groups, so this is a no-op.
     *
     * @param list<string> $groups
     */
    public function withGroups(array $groups): static
    {
        return clone $this;
    }

    /**
     * Set a message for the response envelope.
     *
     * JSON:API spec doesn't support a message field, so this is a no-op.
     */
    public function withMessage(string $message): static
    {
        return clone $this;
    }

    // ── Serialization ──────────────────────────────────────────

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this->resources as $resource) {
            $r = $resource;
            if ($this->sparseFields !== null) {
                $r = $r->withSparseFields($this->sparseFields);
            }
            if ($this->includes !== null) {
                $r = $r->withIncludes($this->includes);
            }
            $result[] = $r->toArray();
        }
        return $result;
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $envelope = ['data' => $this->toArray()];

        // Build meta
        $combinedMeta = $this->meta;
        if ($this->pagination !== null) {
            $combinedMeta['pagination'] = $this->pagination;
        }
        if ($combinedMeta !== []) {
            $envelope['meta'] = $combinedMeta;
        }

        $response = new JsonResponse($envelope, $status);
        $response = $response->withHeader('Content-Type', 'application/vnd.api+json');

        // Add pagination headers
        if ($this->pagination !== null) {
            $response = $response
                ->withHeader('X-Total-Count', (string) $this->pagination['total'])
                ->withHeader('X-Page', (string) $this->pagination['page'])
                ->withHeader('X-Per-Page', (string) $this->pagination['per_page'])
                ->withHeader('X-Last-Page', (string) $this->pagination['last_page']);
        }

        return $response;
    }

    /**
     * Get the count of resources.
     */
    public function count(): int
    {
        return count($this->resources);
    }
}
