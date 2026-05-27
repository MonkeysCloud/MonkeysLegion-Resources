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
use Closure;

/**
 * Conditionally include a field based on a runtime predicate.
 *
 * The condition receives the resource instance and returns a bool.
 *
 * @example #[When(condition: 'isAdmin')]
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class When
{
    /**
     * @param string $condition Method name on the resource to evaluate.
     */
    public function __construct(
        public readonly string $condition,
    ) {}
}
