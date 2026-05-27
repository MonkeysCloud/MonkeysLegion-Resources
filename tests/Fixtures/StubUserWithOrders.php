<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

/**
 * Stub entity with loaded relations for N+1 testing.
 */
final class StubUserWithOrders
{
    /** @var list<StubOrder> */
    public readonly array $orders;

    private bool $ordersLoaded;

    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $name,
        public readonly string $password = 'hashed_secret',
        public readonly string $role = 'user',
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable('2026-01-15T10:00:00Z'),
        ?array $orders = null,
    ) {
        $this->orders = $orders ?? [];
        $this->ordersLoaded = $orders !== null;
    }

    public function isRelationLoaded(string $relation): bool
    {
        return match ($relation) {
            'orders' => $this->ordersLoaded,
            default => false,
        };
    }
}
