<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Fixtures;

/**
 * Stub entity for testing resources.
 */
final class StubUser
{
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $name,
        public readonly string $password = 'hashed_secret',
        public readonly string $role = 'user',
        public readonly \DateTimeImmutable $createdAt = new \DateTimeImmutable('2026-01-15T10:00:00Z'),
    ) {}
}
