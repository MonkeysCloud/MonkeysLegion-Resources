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
 * Mark a property as hidden — never included in resource output.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Hidden {}
