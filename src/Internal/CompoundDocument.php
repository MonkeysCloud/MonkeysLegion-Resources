<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Internal;

use InvalidArgumentException;

/** @internal */
final class CompoundDocument
{
    /** @var array<string, array<string, mixed>> */
    private array $included = [];

    /** @var array<string, true> */
    private array $primary = [];

    /**
     * @param list<string> $paths
     * @return array<string, list<string>>
     */
    public static function includePaths(array $paths): array
    {
        $result = [];
        foreach ($paths as $path) {
            if (in_array('', explode('.', $path), true)) {
                throw new InvalidArgumentException('Include paths must have non-empty relationship names.');
            }
            [$name, $tail] = array_pad(explode('.', $path, 2), 2, null);
            $result[$name] ??= [];
            if ($tail !== null && !in_array($tail, $result[$name], true)) {
                $result[$name][] = $tail;
            }
        }
        return $result;
    }

    /** @param array<string, mixed> $resource */
    public function addPrimary(array $resource): bool
    {
        $key = self::key($resource);
        if (isset($this->primary[$key])) {
            return false;
        }
        $this->primary[$key] = true;
        return true;
    }

    /** @param array<string, mixed> $resource */
    public function addIncluded(array $resource): void
    {
        $this->included[self::key($resource)] ??= $resource;
    }

    /** @return list<array<string, mixed>> */
    public function included(): array
    {
        return array_values(array_diff_key($this->included, $this->primary));
    }

    /** @param array<string, mixed> $resource */
    private static function key(array $resource): string
    {
        return serialize([$resource['type'], $resource['id']]);
    }
}
