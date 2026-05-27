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
 * Assign serialization groups to a property or resource class.
 *
 * Only properties whose groups overlap with the request context are included.
 *
 * @example #[Groups(['public', 'admin'])]
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_CLASS)]
final class Groups
{
    /** @var list<string> */
    public readonly array $groups;

    /**
     * @param list<string> $groups
     */
    public function __construct(array $groups) {
        $this->groups = $groups;
    }
}
