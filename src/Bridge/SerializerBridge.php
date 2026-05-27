<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Bridge;


use MonkeysLegion\Serializer\Contracts\SerializerInterface;
use MonkeysLegion\Serializer\DTO\SerializationContext;

/**
 * Bridge between the Resources layer and the Serializer package.
 *
 * Allows resources to delegate complex normalization to the
 * `monkeyslegion-serializer` package. Useful when entity classes
 * have `#[Serializable]`, `#[Groups]`, `#[Transform]` etc. that
 * the serializer already handles.
 *
 * Usage:
 * ```php
 * $bridge = new SerializerBridge($serializer);
 * $data = $bridge->normalize($entity);
 * $data = $bridge->normalizeCollection($entities);
 * ```
 *
 * Or in a resource:
 * ```php
 * protected function toFields(): array
 * {
 *     return $this->serializer->normalize($this->entity);
 * }
 * ```
 */
final class SerializerBridge
{
    public function __construct(
        private readonly SerializerInterface $serializer,
    ) {}

    /**
     * Normalize an entity to an associative array using the serializer.
     *
     * @param list<string>|null $groups Serialization groups.
     *
     * @return array<string, mixed>
     */
    public function normalize(object $entity, ?array $groups = null): array
    {
        $context = new SerializationContext(groups: $groups ?? []);
        return $this->serializer->normalize($entity, $context);
    }

    /**
     * Normalize a list of entities.
     *
     * @param iterable<object>           $entities
     * @param list<string>|null $groups
     *
     * @return list<array<string, mixed>>
     */
    public function normalizeCollection(iterable $entities, ?array $groups = null): array
    {
        $result = [];
        foreach ($entities as $entity) {
            $result[] = $this->normalize($entity, $groups);
        }
        return $result;
    }

    /**
     * Serialize an entity to JSON string.
     */
    public function toJson(object $entity, ?array $groups = null): string
    {
        $context = new SerializationContext(groups: $groups ?? []);
        return $this->serializer->serialize($entity, 'json', $context);
    }

    /**
     * Get the underlying serializer.
     */
    public function getSerializer(): SerializerInterface
    {
        return $this->serializer;
    }
}
