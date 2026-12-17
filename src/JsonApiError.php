<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources;

use InvalidArgumentException;
use MonkeysLegion\Http\Message\JsonResponse;
use Psr\Http\Message\ResponseInterface;

/** Builds JSON:API error documents without a primary data member. */
final readonly class JsonApiError
{
    /**
     * @param array{pointer?: string, parameter?: string, header?: string}|null $source
     * @param array<string, mixed>|null $meta
     * @param array{about?: string|null, type?: string|null}|null $links
     */
    public function __construct(
        public int $status,
        public ?string $title = null,
        public ?string $detail = null,
        public ?string $code = null,
        public ?array $source = null,
        public ?string $id = null,
        public ?array $meta = null,
        public ?array $links = null,
    ) {
        self::validateStatus($status);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'status' => (string) $this->status,
            'code' => $this->code,
            'title' => $this->title,
            'detail' => $this->detail,
            'source' => $this->source === null ? null : (object) $this->source,
            'links' => $this->links === null ? null : (object) $this->links,
            'meta' => $this->meta === null ? null : (object) $this->meta,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function toResponse(): ResponseInterface
    {
        return self::response([$this]);
    }

    /**
     * If no HTTP status is provided, use the shared error status, or the general
     * 4xx/5xx status when errors differ (5xx takes precedence).
     *
     * @param iterable<JsonApiError> $errors
     * @param array<string, mixed> $meta Optional document-level metadata.
     */
    public static function response(iterable $errors, ?int $status = null, array $meta = []): ResponseInterface
    {
        $items = [];
        $statuses = [];
        foreach ($errors as $error) {
            $items[] = $error->toArray();
            $statuses[$error->status] = true;
        }
        if ($items === []) {
            throw new InvalidArgumentException('A JSON:API error document requires at least one error.');
        }
        $status ??= count($statuses) === 1 ? array_key_first($statuses) : (max(array_keys($statuses)) >= 500 ? 500 : 400);
        self::validateStatus($status);

        $document = ['errors' => $items];
        if ($meta !== []) {
            $document['meta'] = (object) $meta;
        }
        return (new JsonResponse($document, $status))->withHeader('Content-Type', 'application/vnd.api+json');
    }

    private static function validateStatus(int $status): void
    {
        if ($status < 400 || $status > 599) {
            throw new InvalidArgumentException('JSON:API error status must be an HTTP 4xx or 5xx status.');
        }
    }
}
