<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Concerns;

use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;
use ReflectionProperty;

/**
 * Provides conditional field evaluation for resources.
 *
 * Evaluates `#[When]` and `#[WhenLoaded]` attributes to determine
 * whether a property should be included in the output.
 */
trait HasConditionalFields
{
    /**
     * Check if a #[When] condition passes.
     */
    protected function evaluateWhenCondition(ReflectionProperty $prop): bool
    {
        $attrs = $prop->getAttributes(When::class);
        if ($attrs === []) {
            return true;
        }

        /** @var When $when */
        $when = $attrs[0]->newInstance();

        if (method_exists($this, $when->condition)) {
            return (bool) $this->{$when->condition}();
        }

        return true;
    }

    /**
     * Check if a #[WhenLoaded] relation is loaded.
     */
    protected function evaluateWhenLoaded(ReflectionProperty $prop): bool
    {
        $attrs = $prop->getAttributes(WhenLoaded::class);
        if ($attrs === []) {
            return true;
        }

        /** @var WhenLoaded $whenLoaded */
        $whenLoaded = $attrs[0]->newInstance();

        return $this->isRelationLoaded($whenLoaded->relation);
    }

    /**
     * Check if a relation is loaded on the entity.
     */
    abstract protected function isRelationLoaded(string $relation): bool;
}
