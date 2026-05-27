<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Bridge\SerializerBridge;
use MonkeysLegion\Serializer\Contracts\SerializerInterface;
use MonkeysLegion\Serializer\DTO\DeserializationContext;
use MonkeysLegion\Serializer\DTO\SerializationContext;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SerializerBridge.
 */
final class SerializerBridgeTest extends TestCase
{
    private SerializerBridge $bridge;
    private SerializerInterface $serializer;

    protected function setUp(): void
    {
        $this->serializer = new class implements SerializerInterface {
            public function normalize(object $object, ?SerializationContext $context = null): array
            {
                return ['name' => $object->name ?? 'unknown', 'groups' => $context?->groups];
            }

            public function serialize(object $object, string $format = 'json', ?SerializationContext $context = null): string
            {
                return json_encode($this->normalize($object, $context), JSON_THROW_ON_ERROR);
            }

            public function denormalize(array $data, string $class, ?DeserializationContext $context = null): object
            {
                return (object) $data;
            }

            public function deserialize(string $data, string $class, string $format = 'json', ?DeserializationContext $context = null): object
            {
                return (object) json_decode($data, true, 512, JSON_THROW_ON_ERROR);
            }
        };

        $this->bridge = new SerializerBridge($this->serializer);
    }

    #[Test]
    public function normalize_returns_array(): void
    {
        $entity = (object) ['name' => 'Alice'];
        $result = $this->bridge->normalize($entity);

        self::assertSame('Alice', $result['name']);
        self::assertSame([], $result['groups']);
    }

    #[Test]
    public function normalize_with_groups(): void
    {
        $entity = (object) ['name' => 'Bob'];
        $result = $this->bridge->normalize($entity, ['admin']);

        self::assertSame(['admin'], $result['groups']);
    }

    #[Test]
    public function normalize_collection(): void
    {
        $entities = [
            (object) ['name' => 'Alice'],
            (object) ['name' => 'Bob'],
        ];

        $result = $this->bridge->normalizeCollection($entities);

        self::assertCount(2, $result);
        self::assertSame('Alice', $result[0]['name']);
        self::assertSame('Bob', $result[1]['name']);
    }

    #[Test]
    public function normalize_collection_with_groups(): void
    {
        $result = $this->bridge->normalizeCollection(
            [(object) ['name' => 'X']],
            ['public'],
        );

        self::assertSame(['public'], $result[0]['groups']);
    }

    #[Test]
    public function to_json(): void
    {
        $entity = (object) ['name' => 'Alice'];
        $json = $this->bridge->toJson($entity);

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Alice', $decoded['name']);
    }

    #[Test]
    public function to_json_with_groups(): void
    {
        $entity = (object) ['name' => 'Bob'];
        $json = $this->bridge->toJson($entity, ['api']);

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['api'], $decoded['groups']);
    }

    #[Test]
    public function get_serializer(): void
    {
        self::assertSame($this->serializer, $this->bridge->getSerializer());
    }
}
