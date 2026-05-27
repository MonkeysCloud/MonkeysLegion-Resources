<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Contracts;

use Psr\Http\Message\ResponseInterface;

/**
 * Contract for a collection of API resources.
 */
interface ResourceCollectionInterface
{
    /**
     * Transform the collection into an array of resource arrays.
     *
     * @return list<array<string, mixed>>
     */
    public function toArray(): array;

    /**
     * Add pagination metadata to the collection.
     */
    public function paginate(int $total, int $page, int $perPage): static;

    /**
     * Add arbitrary metadata to the response envelope.
     *
     * @param array<string, mixed> $meta
     */
    public function withMeta(array $meta): static;

    /**
     * Set the wrapper key for the data array (null to disable wrapping).
     */
    public function withWrap(?string $wrap): static;

    /**
     * Set active serialization groups for all resources.
     *
     * @param list<string> $groups
     */
    public function withGroups(array $groups): static;

    /**
     * Set a message for the response envelope.
     */
    public function withMessage(string $message): static;

    /**
     * Get the count of resources in the collection.
     */
    public function count(): int;

    /**
     * Convert the collection to a PSR-7 JSON response.
     */
    public function toResponse(int $status = 200): ResponseInterface;
}
