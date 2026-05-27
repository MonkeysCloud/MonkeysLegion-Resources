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
 * Mark a property as a computed virtual field.
 *
 * Computed fields have no backing entity property — they derive their
 * value from a property hook `get` expression.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Computed {}
