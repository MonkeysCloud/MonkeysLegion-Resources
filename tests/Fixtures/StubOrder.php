<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

/**
 * Stub entity with loaded relations.
 */
final class StubOrder
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly float $total,
        public readonly string $status = 'pending',
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable('2026-02-10T14:30:00Z'),
    ) {}
}
