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
 * Contract for a single API resource.
 */
interface ResourceInterface
{
    /**
     * Create a resource instance wrapping the given entity.
     */
    public static function make(object $entity): static;

    /**
     * Create a collection of resources from an iterable of entities.
     */
    public static function collection(iterable $entities): ResourceCollectionInterface;

    /**
     * Transform the resource into an associative array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;

    /**
     * Convert the resource to a PSR-7 JSON response.
     */
    public function toResponse(int $status = 200): ResponseInterface;
}
