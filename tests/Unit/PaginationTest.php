<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Pagination\CursorPaginator;
use MonkeysLegion\Pagination\OffsetPaginator;
use MonkeysLegion\Pagination\PaginationResult;
use MonkeysLegion\Resources\Tests\Fixtures\MethodUserResource;
use MonkeysLegion\Resources\Tests\Fixtures\StubUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for Resources ↔ Pagination integration.
 */
final class PaginationTest extends TestCase
{
    #[Test]
    public function resource_collection_uses_offset_paginator_meta(): void
    {
        $users = [
            new StubUser(id: 1, email: 'a@t.com', name: 'Alice'),
            new StubUser(id: 2, email: 'b@t.com', name: 'Bob'),
        ];

        $response = MethodUserResource::collection($users)
            ->paginate(total: 50, page: 2, perPage: 25)
            ->toResponse();

        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(50, $body['meta']['pagination']['total']);
        self::assertSame(2, $body['meta']['pagination']['page']);
    }

    #[Test]
    public function pagination_result_with_resource_transformer(): void
    {
        $paginator = new OffsetPaginator(
            [
                new StubUser(id: 1, email: 'a@t.com', name: 'Alice'),
                new StubUser(id: 2, email: 'b@t.com', name: 'Bob'),
            ],
            total: 50,
            page: 1,
            perPage: 25,
        );

        $result = new PaginationResult($paginator);
        $array = $result->toArray(
            fn(StubUser $user) => MethodUserResource::make($user)->toArray(),
        );

        self::assertCount(2, $array['data']);
        self::assertSame('a@t.com', $array['data'][0]['email']);
        self::assertSame(50, $array['meta']['total']);
    }

    #[Test]
    public function cursor_paginator_with_resource_transformer(): void
    {
        $paginator = new CursorPaginator(
            [new StubUser(id: 1, email: 'a@t.com', name: 'Alice')],
            perPage: 25,
            nextCursor: '42',
        );

        $result = new PaginationResult($paginator);
        $array = $result->toArray(
            fn(StubUser $user) => MethodUserResource::make($user)->toArray(),
        );

        self::assertCount(1, $array['data']);
        self::assertSame('a@t.com', $array['data'][0]['email']);
        self::assertTrue($array['meta']['has_more']);
        self::assertSame('42', $array['meta']['next_cursor']);
    }

    #[Test]
    public function offset_paginator_link_header_generation(): void
    {
        $paginator = new OffsetPaginator([], total: 100, page: 3, perPage: 10);
        $header = $paginator->toLinkHeader('/api/users');

        self::assertStringContainsString('rel="first"', $header);
        self::assertStringContainsString('rel="last"', $header);
        self::assertStringContainsString('rel="prev"', $header);
        self::assertStringContainsString('rel="next"', $header);
    }

    #[Test]
    public function cursor_paginator_json_api_links(): void
    {
        $paginator = new CursorPaginator(
            [],
            perPage: 10,
            cursor: 'abc',
            nextCursor: 'xyz',
        );

        $links = $paginator->toJsonApiLinks('/api/users');

        self::assertStringContainsString('page[after]=abc', $links['self']);
        self::assertStringContainsString('page[after]=xyz', $links['next']);
        self::assertNull($links['prev']);
    }
}
