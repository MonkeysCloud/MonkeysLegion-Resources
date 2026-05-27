<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Attributes;

use Attribute;

/**
 * Annotate a resource field with API/OpenAPI metadata.
 *
 * Used by the OpenAPI schema generator to produce accurate
 * `components.schemas` entries from resource classes.
 *
 * @example #[ApiField(type: 'string', format: 'email', description: 'User email')]
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ApiField
{
    public function __construct(
        public readonly ?string $type = null,
        public readonly ?string $format = null,
        public readonly ?string $description = null,
        public readonly ?string $example = null,
        public readonly bool $nullable = false,
        public readonly bool $deprecated = false,
    ) {}
}
