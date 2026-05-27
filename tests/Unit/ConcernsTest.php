<?php
declare(strict_types=1);

namespace MonkeysLegion\Resources\Tests\Unit;

use MonkeysLegion\Resources\Concerns\HasConditionalFields;
use MonkeysLegion\Resources\Concerns\HasLinks;
use MonkeysLegion\Resources\Concerns\HasMeta;
use MonkeysLegion\Resources\Attributes\When;
use MonkeysLegion\Resources\Attributes\WhenLoaded;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests for Concern traits.
 */
final class ConcernsTest extends TestCase
{
    // ── HasMeta ───────────────────────────────────────────────

    #[Test]
    public function has_meta_with_meta_merges(): void
    {
        $obj = $this->createHasMetaUser();
        $with = $obj->withMeta(['key' => 'val']);

        self::assertNotSame($obj, $with);
        self::assertSame('val', $with->exposeMeta()['key']);
    }

    #[Test]
    public function has_meta_accumulates(): void
    {
        $obj = $this->createHasMetaUser();
        $with = $obj->withMeta(['a' => 1])->withMeta(['b' => 2]);

        self::assertSame(1, $with->exposeMeta()['a']);
        self::assertSame(2, $with->exposeMeta()['b']);
    }

    #[Test]
    public function has_meta_with_message(): void
    {
        $obj = $this->createHasMetaUser();
        $with = $obj->withMessage('Hello');

        self::assertNotSame($obj, $with);
        self::assertSame('Hello', $with->exposeMessage());
    }

    #[Test]
    public function has_meta_defaults(): void
    {
        $obj = $this->createHasMetaUser();

        self::assertSame([], $obj->exposeMeta());
        self::assertNull($obj->exposeMessage());
    }

    // ── HasLinks ──────────────────────────────────────────────

    #[Test]
    public function has_links_returns_empty_by_default(): void
    {
        $obj = new class {
            use HasLinks;
            public function callLinks(object $e): array { return $this->toLinks($e); }
        };

        self::assertSame([], $obj->callLinks(new \stdClass()));
    }

    // ── HasConditionalFields ──────────────────────────────────

    #[Test]
    public function when_condition_passes_with_no_attribute(): void
    {
        $obj = $this->createConditionalUser();

        // Property without #[When] → should return true
        $ref = new ReflectionProperty($obj, 'plainProp');
        self::assertTrue($obj->exposeEvaluateWhen($ref));
    }

    #[Test]
    public function when_loaded_passes_with_no_attribute(): void
    {
        $obj = $this->createConditionalUser();

        // Property without #[WhenLoaded] → should return true
        $ref = new ReflectionProperty($obj, 'plainProp');
        self::assertTrue($obj->exposeEvaluateLoaded($ref));
    }

    // ── Helpers ────────────────────────────────────────────────

    private function createHasMetaUser(): object
    {
        return new class {
            use HasMeta;
            public function exposeMeta(): array { return $this->getMetaData(); }
            public function exposeMessage(): ?string { return $this->getMessageText(); }
        };
    }

    private function createConditionalUser(): object
    {
        return new class {
            use HasConditionalFields;

            public string $plainProp = 'hello';

            protected function isRelationLoaded(string $relation): bool
            {
                return false;
            }

            public function exposeEvaluateWhen(ReflectionProperty $prop): bool
            {
                return $this->evaluateWhenCondition($prop);
            }

            public function exposeEvaluateLoaded(ReflectionProperty $prop): bool
            {
                return $this->evaluateWhenLoaded($prop);
            }
        };
    }
}
