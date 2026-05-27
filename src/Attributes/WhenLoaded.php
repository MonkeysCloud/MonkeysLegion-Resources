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
 * Include this field only if the named relation is already loaded.
 *
 * Prevents N+1 queries by checking if the relation has been
 * eagerly loaded before serialization.
 *
 * @example #[WhenLoaded('orders')]
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class WhenLoaded
{
    public function __construct(
        public readonly string $relation,
    ) {}
}
