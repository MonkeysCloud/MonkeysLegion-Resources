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
 * Wraps an iterable of entities as a typed resource collection.
 *
 * Supports pagination metadata and response envelope.
 */
final class ResourceCollection implements ResourceCollectionInterface
{
    /** @var list<JsonResource> */
    private array $resources = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    /** @var array{total: int, page: int, per_page: int, last_page: int, has_more: bool}|null */
    private ?array $pagination = null;

    private ?string $message = null;

    /** @var list<string> */
    private array $activeGroups = [];

    /** @var string|null Wrapper key for the data array. */
    private ?string $wrap = 'data';

    /**
     * @param class-string<JsonResource> $resourceClass
     * @param iterable<object>           $entities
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
     * Set a message for the response envelope.
     */
    public function withMessage(string $message): static
    {
        $clone = clone $this;
        $clone->message = $message;
        return $clone;
    }

    /**
     * Set the wrapper key (null to disable wrapping).
     */
    public function withWrap(?string $wrap): static
    {
        $clone = clone $this;
        $clone->wrap = $wrap;
        return $clone;
    }

    /**
     * Set active serialization groups for all resources.
     *
     * @param list<string> $groups
     */
    public function withGroups(array $groups): static
    {
        $clone = clone $this;
        $clone->activeGroups = $groups;
        return $clone;
    }

    // ── Serialization ──────────────────────────────────────────

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        $result = [];
        foreach ($this->resources as $resource) {
            if ($this->activeGroups !== []) {
                $resource = $resource->withGroups($this->activeGroups);
            }
            $result[] = $resource->toArray();
        }
        return $result;
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $items = $this->toArray();

        // Build envelope
        $envelope = [];

        if ($this->wrap !== null) {
            $envelope[$this->wrap] = $items;
        } else {
            $envelope = $items;
        }

        // Add meta if present
        $combinedMeta = $this->meta;
        if ($this->pagination !== null) {
            $combinedMeta['pagination'] = $this->pagination;
        }

        if ($this->wrap !== null && $combinedMeta !== []) {
            $envelope['meta'] = $combinedMeta;
        }

        $response = new JsonResponse($envelope, $status);

        // Add pagination headers
        if ($this->pagination !== null) {
            $response = $response
                ->withHeader('X-Total-Count', (string) $this->pagination['total'])
                ->withHeader('X-Page', (string) $this->pagination['page'])
                ->withHeader('X-Per-Page', (string) $this->pagination['per_page'])
                ->withHeader('X-Last-Page', (string) $this->pagination['last_page']);
        }

        if ($this->message !== null) {
            $response = $response->withEnvelope(message: $this->message);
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
