<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Concerns;

/**
 * Adds metadata support to a resource or collection.
 *
 * Provides `withMeta()` for arbitrary metadata and
 * `withMessage()` for response envelope messages.
 */
trait HasMeta
{
    /** @var array<string, mixed> */
    private array $metaData = [];

    private ?string $messageText = null;

    /**
     * Add arbitrary metadata.
     *
     * @param array<string, mixed> $meta
     */
    public function withMeta(array $meta): static
    {
        $clone = clone $this;
        $clone->metaData = array_merge($clone->metaData, $meta);
        return $clone;
    }

    /**
     * Set a response message.
     */
    public function withMessage(string $message): static
    {
        $clone = clone $this;
        $clone->messageText = $message;
        return $clone;
    }

    /**
     * Get the accumulated metadata.
     *
     * @return array<string, mixed>
     */
    protected function getMetaData(): array
    {
        return $this->metaData;
    }

    /**
     * Get the message text.
     */
    protected function getMessageText(): ?string
    {
        return $this->messageText;
    }
}
