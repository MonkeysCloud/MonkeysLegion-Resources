<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources;

use InvalidArgumentException;
use MonkeysLegion\Http\Message\JsonResponse;
use MonkeysLegion\Http\Message\Uri;
use MonkeysLegion\Resources\Contracts\ResourceCollectionInterface;
use MonkeysLegion\Resources\Internal\CompoundDocument;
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

    private ?Uri $pageUri = null;

    /** @var list<string>|null */
    private ?array $sparseFields = null;

    /** @var array<string, list<string>> */
    private array $fieldsets = [];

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

    /** Add metadata for a pre-sliced page and optionally build navigation links from its URL. */
    public function paginate(int $total, int $page, int $perPage, ?string $url = null): static
    {
        if ($total < 0 || $page < 1 || $perPage < 1) {
            throw new InvalidArgumentException('Pagination requires total >= 0, page >= 1 and perPage >= 1.');
        }
        $clone = clone $this;
        $clone->pageUri = $url === null ? null : new Uri($url);
        $lastPage = intdiv($total, $perPage) + (int) ($total % $perPage !== 0);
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
     * Request a compound document across the collection.
     *
     * @param list<string> $includes
     */
    public function withIncludes(array $includes): static
    {
        $clone = clone $this;
        CompoundDocument::includePaths($includes);
        $clone->includes = $includes;
        return $clone;
    }

    /** @param array<string, list<string>> $fieldsets */
    public function withFieldsets(array $fieldsets): static
    {
        $clone = clone $this;
        $clone->fieldsets = $fieldsets;
        $clone->sparseFields = null;
        return $clone;
    }

    /**
     * Compatibility no-op; JSON:API uses 'data' for primary data.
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
        return $this->serialize(new CompoundDocument());
    }

    /**
     * @internal
     * @return list<JsonApiResource>
     */
    public function items(): array
    {
        return $this->resources;
    }

    /**
     * @internal
     * @return array<string, list<string>>
     */
    public function fieldsetsFor(JsonApiResource $resource): array
    {
        return $this->sparseFields === null
            ? $this->fieldsets
            : [$resource->identifier()['type'] => $this->sparseFields] + $this->fieldsets;
    }

    /** @return list<array<string, mixed>> */
    private function serialize(CompoundDocument $document): array
    {
        $result = [];
        foreach ($this->resources as $resource) {
            $data = $resource->serialize($document, $this->fieldsetsFor($resource), $this->includes ?? []);
            if ($document->addPrimary($data)) {
                $result[] = $data;
            }
        }
        return $result;
    }

    // ── Response ───────────────────────────────────────────────

    public function toResponse(int $status = 200): ResponseInterface
    {
        $document = new CompoundDocument();
        $envelope = ['data' => $this->serialize($document)];
        if ($this->includes !== null) {
            $envelope['included'] = $document->included();
        }

        // Build meta
        $combinedMeta = $this->meta;
        if ($this->pagination !== null) {
            $combinedMeta['pagination'] = $this->pagination;
            if ($this->pageUri !== null) {
                $envelope['links'] = $this->paginationLinks($this->pageUri, $this->pagination);
            }
        }
        if ($combinedMeta !== []) {
            $envelope['meta'] = (object) $combinedMeta;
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
     * @param array{total: int, page: int, per_page: int, last_page: int, has_more: bool} $pagination
     * @return array<string, string|null>
     */
    private function paginationLinks(Uri $uri, array $pagination): array
    {
        $page = $pagination['page'];
        $size = $pagination['per_page'];
        $last = $pagination['last_page'];
        $parts = [];
        foreach (explode('&', $uri->getQuery()) as $part) {
            $key = urldecode(explode('=', $part, 2)[0]);
            if ($part !== '' && $key !== 'page[number]' && $key !== 'page[size]') {
                $parts[] = $part;
            }
        }
        $link = static fn (int $number): string => (string) $uri->withQuery(implode('&', [
            ...$parts,
            'page%5Bnumber%5D=' . $number,
            'page%5Bsize%5D=' . $size,
        ]));

        return [
            'self' => $link($page),
            'first' => $link(1),
            'last' => $link(max(1, $last)),
            'prev' => $page > 1 && $last > 0 ? $link(min($page - 1, $last)) : null,
            'next' => $pagination['has_more'] ? $link($page + 1) : null,
        ];
    }

    /**
     * Get the count of resources.
     */
    public function count(): int
    {
        return count($this->resources);
    }
}
