<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Integration;

use InvalidArgumentException;
use MonkeysLegion\Resources\JsonApiError;
use MonkeysLegion\Resources\Tests\Fixtures\JsonApiGraphResource as Graph;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class JsonApiConformanceTest extends TestCase
{
    public function testNestedIncludesUseLinkageAndTypeSpecificFieldsets(): void
    {
        $person = self::entity('people', 7, 'Author');
        $comment = self::entity('comments', 7, 'Comment', ['author' => fn () => Graph::make($person)]);
        $skipped = static fn () => self::fail('An excluded, unrequested closure must not run.');
        $article = self::entity('articles', 7, 'Article', [
            'comments' => fn () => Graph::collection([$comment]),
            'editor' => fn () => Graph::make($person),
            'hidden' => $skipped,
        ]);
        $other = self::entity('articles', 8, 'Other', $article->relationships);

        $body = self::body(Graph::collection([$article, $other, $article])
            ->withFieldsets(['articles' => ['name', 'editor'], 'comments' => ['name', 'author'], 'people' => []])
            ->withIncludes(['comments.author', 'editor', 'comments.author'])
            ->toResponse());

        self::assertCount(2, $body->data);
        self::assertSame('7', $body->data[0]->id);
        self::assertSame(['name' => 'Article'], (array) $body->data[0]->attributes);
        self::assertSame(['editor'], array_keys((array) $body->data[0]->relationships));
        self::assertSame(['type' => 'people', 'id' => '7'], (array) $body->data[0]->relationships->editor->data);
        $included = array_column($body->included, null, 'type');
        self::assertCount(2, $body->included);
        self::assertSame(['type' => 'people', 'id' => '7'], (array) $included['people']);
        self::assertSame(['name' => 'Comment'], (array) $included['comments']->attributes);
        self::assertSame('7', $included['comments']->relationships->author->data->id);
    }

    public function testIncludedResourcesAndCollectionsRetainLocalFieldsets(): void
    {
        $author = self::entity('people', 2, 'Author');
        $editor = self::entity('people', 3, 'Editor');
        $reviewer = self::entity('people', 4, 'Reviewer');
        $article = Graph::make(self::entity('articles', 1, 'Article', [
            'author' => Graph::make($author)->withSparseFields(['name']),
            'editors' => Graph::collection([$editor])->withSparseFields(['name']),
            'reviewers' => Graph::collection([$reviewer])->withFieldsets(['people' => ['name']]),
        ]))->withIncludes(['author', 'editors', 'reviewers']);

        $body = self::body($article->toResponse());
        self::assertCount(3, $body->included);
        foreach (['2' => 'Author', '3' => 'Editor', '4' => 'Reviewer'] as $id => $name) {
            $included = array_column($body->included, null, 'id')[$id];
            self::assertSame(['name' => $name], (array) $included->attributes);
        }

        $body = self::body($article->withFieldsets(['people' => []])->toResponse());
        self::assertCount(3, $body->included);
        foreach ($body->included as $included) {
            self::assertObjectNotHasProperty('attributes', $included);
        }
    }

    public function testEmptyIncludeAndFieldsetsAreDifferentFromAnOmittedOption(): void
    {
        $person = self::entity('people', 2, 'Author', [
            'unused' => static fn () => self::fail('Linkage alone must not serialize child relationships.'),
        ]);
        $resource = Graph::make(self::entity('articles', 1, 'Article', [
            'author' => fn () => Graph::make($person),
            'editor' => null,
            'comments' => [],
            'tag' => ['type' => 'tags', 'id' => '3'],
        ]));
        $body = self::body($resource->toResponse());
        self::assertObjectNotHasProperty('included', $body);
        self::assertSame(['type' => 'people', 'id' => '2'], (array) $body->data->relationships->author->data);
        self::assertSame(['type' => 'tags', 'id' => '3'], (array) $body->data->relationships->tag->data);
        self::assertNull($body->data->relationships->editor->data);
        self::assertSame([], $body->data->relationships->comments->data);
        $filtered = self::body($resource->withSparseFields([])->withIncludes([])->toResponse());
        self::assertSame([], $filtered->included);
        self::assertSame(['type' => 'articles', 'id' => '1'], (array) $filtered->data);
        self::assertObjectHasProperty('relationships', self::body($resource->toResponse())->data);
    }

    public function testCyclesDoNotDuplicatePrimaryDataInIncluded(): void
    {
        $article = self::entity('articles', 1, 'Article');
        $person = self::entity('people', 1, 'Person', ['article' => fn () => Graph::make($article)]);
        $article->relationships = ['author' => fn () => Graph::make($person)];
        $body = self::body(Graph::make($article)->withIncludes(['author.article.author'])->toResponse());
        self::assertSame(['people'], array_column($body->included, 'type'));
        self::assertSame(['type' => 'articles', 'id' => '1'], (array) $body->included[0]->relationships->article->data);
    }

    public function testUnknownNestedIncludeIsRejected(): void
    {
        $article = self::entity('articles', 1, 'Article', ['author' => Graph::make(self::entity('people', 2, 'Author'))]);
        $this->expectException(InvalidArgumentException::class);
        Graph::make($article)->withIncludes(['author.unknown'])->toResponse();
    }

    public function testMalformedIncludeIsRejectedEvenForAnEmptyCollection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Graph::collection([])->withIncludes(['author..articles']);
    }

    public function testPaginationPreservesFiltersAndReplacesExistingPageParameters(): void
    {
        $collection = Graph::collection([self::entity('articles', 1, 'Article')]);
        $response = $collection->paginate(21, 2, 10, '/articles?filter%5Btag%5D=a&filter%5Btag%5D=b&page[number]=9&fields%5Barticles%5D=name&page%5Bsize%5D=1#top')
            ->withMeta(['source' => 'test'])->toResponse();
        $body = self::body($response);
        self::assertSame('test', $body->meta->source);
        self::assertSame(['total' => 21, 'page' => 2, 'per_page' => 10, 'last_page' => 3, 'has_more' => true], (array) $body->meta->pagination);
        foreach (['self' => 2, 'first' => 1, 'last' => 3, 'prev' => 1, 'next' => 3] as $name => $page) {
            self::assertSame('/articles?filter%5Btag%5D=a&filter%5Btag%5D=b&fields%5Barticles%5D=name&page%5Bnumber%5D=' . $page . '&page%5Bsize%5D=10#top', $body->links->$name);
        }
        self::assertSame('21', $response->getHeaderLine('X-Total-Count'));
        self::assertSame('2', $response->getHeaderLine('X-Page'));
        self::assertSame('10', $response->getHeaderLine('X-Per-Page'));
        self::assertSame('3', $response->getHeaderLine('X-Last-Page'));
        self::assertObjectNotHasProperty('links', self::body($collection->toResponse()));
    }

    public function testEmptyAndLastPagesHaveNoNextLink(): void
    {
        $empty = self::body(Graph::collection([])->withIncludes([])->paginate(0, 1, 10, '/articles')->toResponse());
        self::assertSame([], $empty->data);
        self::assertSame([], $empty->included);
        self::assertSame(0, $empty->meta->pagination->last_page);
        self::assertSame($empty->links->first, $empty->links->last);
        self::assertNull($empty->links->prev);
        self::assertNull($empty->links->next);
        $last = self::body(Graph::collection([])->paginate(PHP_INT_MAX, PHP_INT_MAX, 1, '/articles')->toResponse());
        self::assertSame(PHP_INT_MAX, $last->meta->pagination->last_page);
        self::assertNull($last->links->next);
    }

    #[DataProvider('invalidPagination')]
    public function testInvalidPaginationIsRejected(int $total, int $page, int $size): void
    {
        $this->expectException(InvalidArgumentException::class);
        Graph::collection([])->paginate($total, $page, $size);
    }

    public static function invalidPagination(): iterable
    {
        yield [-1, 1, 10];
        yield [10, 0, 10];
        yield [10, 1, 0];
    }

    public function testErrorDocumentHasOnlyErrorsAndOptionalMeta(): void
    {
        $error = new JsonApiError(422, 'Invalid title', 'Required', 'missing_title', ['pointer' => '/data/attributes/title']);
        $second = new JsonApiError(422, source: ['parameter' => 'include'], meta: []);
        $response = JsonApiError::response((static function () use ($error, $second) {
            yield 'first' => $error;
            yield 'second' => $second;
        })(), meta: ['request' => 'test']);
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(422, $error->toResponse()->getStatusCode());
        $body = self::body($response);
        self::assertSame(['errors', 'meta'], array_keys((array) $body));
        self::assertCount(2, $body->errors);
        self::assertSame('422', $body->errors[0]->status);
        self::assertSame('missing_title', $body->errors[0]->code);
        self::assertSame('/data/attributes/title', $body->errors[0]->source->pointer);
        self::assertSame('include', $body->errors[1]->source->parameter);
        self::assertIsObject($body->errors[1]->meta);
        self::assertObjectNotHasProperty('detail', $body->errors[1]);
        self::assertSame('test', $body->meta->request);
    }

    public function testErrorStatusCanBeInferredOrExplicit(): void
    {
        self::assertSame(400, JsonApiError::response([new JsonApiError(403), new JsonApiError(404)])->getStatusCode());
        self::assertSame(500, JsonApiError::response([new JsonApiError(403), new JsonApiError(503)])->getStatusCode());
        self::assertSame(409, JsonApiError::response([new JsonApiError(422)], 409)->getStatusCode());
    }

    public function testEmptyErrorDocumentIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        JsonApiError::response([]);
    }

    public function testSuccessStatusIsRejectedForErrors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        JsonApiError::response([new JsonApiError(422)], 200);
    }

    private static function entity(string $type, int $id, string $name, array $relationships = []): object
    {
        return (object) compact('type', 'id', 'name', 'relationships');
    }

    private static function body(ResponseInterface $response): object
    {
        self::assertSame('application/vnd.api+json', $response->getHeaderLine('Content-Type'));
        return json_decode((string) $response->getBody(), false, 512, JSON_THROW_ON_ERROR);
    }
}
