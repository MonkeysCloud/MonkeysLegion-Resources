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
 * Adds `links` support to a resource.
 *
 * Override `toLinks()` to define resource-level links.
 */
trait HasLinks
{
    /**
     * Define the resource links.
     *
     * @return array<string, string>
     */
    protected function toLinks(object $entity): array
    {
        return [];
    }
}
