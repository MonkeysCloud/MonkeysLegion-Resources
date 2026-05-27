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
 * Mark a property as exposed in the resource output.
 *
 * Optionally override the serialized field name.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Expose
{
    public function __construct(
        public readonly ?string $name = null,
    ) {}
}
