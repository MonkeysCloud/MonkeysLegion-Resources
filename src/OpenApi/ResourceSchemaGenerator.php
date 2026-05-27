<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\OpenApi;

use MonkeysLegion\OpenApi\OpenApiGenerator;
use MonkeysLegion\Resources\Attributes\ApiField;
use MonkeysLegion\Resources\Attributes\Computed;
use MonkeysLegion\Resources\Attributes\Expose;
use MonkeysLegion\Resources\Attributes\Groups;
use MonkeysLegion\Resources\Attributes\Hidden;
use MonkeysLegion\Resources\JsonApiResource;
use MonkeysLegion\Resources\JsonResource;
use ReflectionClass;
use ReflectionProperty;

/**
 * Generates OpenAPI 3.1 component schemas from resource classes
 * and integrates them into the monkeyslegion-openapi generator.
 *
 * Reads `#[ApiField]`, `#[Expose]`, `#[Computed]`, and `#[Hidden]`
 * attributes to produce schemas for `components.schemas`.
 *
 * Supports both property-hook resources (JsonResource subclasses) and
 * method-based JSON:API resources (JsonApiResource subclasses).
 *
 * Usage:
 * ```php
 * $schemaGen = new ResourceSchemaGenerator($openApiGenerator);
 *
 * // Generate a single schema
 * $schema = $schemaGen->generate(UserResource::class);
 *
 * // Merge all resource schemas into the OpenAPI spec
 * $spec = $schemaGen->mergeIntoSpec([
 *     UserResource::class,
 *     OrderResource::class,
 * ]);
 * ```
 */
final class ResourceSchemaGenerator
{
    public function __construct(
        private readonly ?OpenApiGenerator $openApi = null,
    ) {}

    /**
     * Generate an OpenAPI 3.1 schema for a single resource class.
     *
     * @param class-string $resourceClass Fully qualified resource class name.
     *
     * @return array<string, mixed> OpenAPI schema object.
     */
    public function generate(string $resourceClass): array
    {
        $ref = new ReflectionClass($resourceClass);

        if ($ref->isSubclassOf(JsonApiResource::class)) {
            return $this->generateJsonApiSchema($ref);
        }

        return $this->generateJsonResourceSchema($ref);
    }

    /**
     * Generate schemas for multiple resource classes.
     *
     * Returns a map suitable for merging into `components.schemas`.
     *
     * @param list<class-string> $resourceClasses
     *
     * @return array<string, array<string, mixed>>
     */
    public function generateAll(array $resourceClasses): array
    {
        $schemas = [];

        foreach ($resourceClasses as $class) {
            $name = $this->resolveSchemaName($class);
            $schemas[$name] = $this->generate($class);
        }

        return $schemas;
    }

    /**
     * Merge generated resource schemas into the OpenAPI spec.
     *
     * If constructed with an OpenApiGenerator, takes the base spec from it.
     * Otherwise takes a raw spec array.
     *
     * @param list<class-string>        $resourceClasses Resource classes to generate.
     * @param array<string, mixed>|null $spec            Optional raw spec (used when no OpenApiGenerator).
     *
     * @return array<string, mixed> The complete spec with resource schemas merged.
     */
    public function mergeIntoSpec(array $resourceClasses, ?array $spec = null): array
    {
        // Get base spec from OpenApiGenerator or from parameter
        if ($spec === null && $this->openApi !== null) {
            $spec = $this->openApi->toArray();
        }

        if ($spec === null) {
            $spec = [
                'openapi' => '3.1.0',
                'info'    => ['title' => 'API', 'version' => '1.0.0'],
                'paths'   => (object) [],
            ];
        }

        $schemas = $this->generateAll($resourceClasses);

        $existing = $spec['components']['schemas'] ?? [];
        $spec['components']['schemas'] = array_merge($existing, $schemas);

        return $spec;
    }

    /**
     * Get the underlying OpenApiGenerator (null if not set).
     */
    public function getOpenApiGenerator(): ?OpenApiGenerator
    {
        return $this->openApi;
    }

    // ── JsonResource (property-hook based) ─────────────────────

    /**
     * @param ReflectionClass<JsonResource> $ref
     *
     * @return array<string, mixed>
     */
    private function generateJsonResourceSchema(ReflectionClass $ref): array
    {
        $properties = [];
        $required = [];

        foreach ($ref->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
            // Skip base class properties
            if ($prop->getDeclaringClass()->getName() === JsonResource::class) {
                continue;
            }

            // Skip hidden
            if ($prop->getAttributes(Hidden::class) !== []) {
                continue;
            }

            $isExposed = $prop->getAttributes(Expose::class) !== [];
            $isComputed = $prop->getAttributes(Computed::class) !== [];
            if (!$isExposed && !$isComputed) {
                continue;
            }

            // Determine key name
            $key = $prop->getName();
            $exposeAttrs = $prop->getAttributes(Expose::class);
            if ($exposeAttrs !== []) {
                /** @var Expose $expose */
                $expose = $exposeAttrs[0]->newInstance();
                if ($expose->name !== null) {
                    $key = $expose->name;
                }
            }

            // Build property schema
            $propSchema = $this->buildPropertySchema($prop);

            $properties[$key] = $propSchema;

            // Non-nullable exposed fields are required
            if (!($propSchema['nullable'] ?? false)) {
                $required[] = $key;
            }
        }

        $schema = [
            'type' => 'object',
            'properties' => (object) $properties,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        // Class-level groups as x-extension
        $groupAttrs = $ref->getAttributes(Groups::class);
        if ($groupAttrs !== []) {
            /** @var Groups $groups */
            $groups = $groupAttrs[0]->newInstance();
            $schema['x-groups'] = $groups->groups;
        }

        return $schema;
    }

    // ── JsonApiResource (method-based) ─────────────────────────

    /**
     * Generate a JSON:API envelope schema.
     *
     * @param ReflectionClass<JsonApiResource> $ref
     *
     * @return array<string, mixed>
     */
    private function generateJsonApiSchema(ReflectionClass $ref): array
    {
        // Read the $type property
        $type = $this->resolveJsonApiType($ref);

        // Try to introspect toAttributes() return via #[ApiField] on properties
        $attributeProperties = $this->introspectMethodReturnFields($ref, 'toAttributes');
        $relationshipNames = $this->introspectMethodReturnFields($ref, 'toRelationships');

        $dataSchema = [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'example' => $type],
                'id' => ['type' => 'string'],
            ],
            'required' => ['type', 'id'],
        ];

        if ($attributeProperties !== []) {
            $dataSchema['properties']['attributes'] = [
                'type' => 'object',
                'properties' => (object) $attributeProperties,
            ];
        }

        if ($relationshipNames !== []) {
            $relProps = [];
            foreach ($relationshipNames as $name => $def) {
                $relProps[$name] = [
                    'type' => 'object',
                    'properties' => [
                        'data' => ['type' => 'object'],
                    ],
                ];
            }
            $dataSchema['properties']['relationships'] = [
                'type' => 'object',
                'properties' => (object) $relProps,
            ];
        }

        return [
            'type' => 'object',
            'properties' => [
                'data' => $dataSchema,
            ],
            'required' => ['data'],
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────

    /**
     * Build an OpenAPI property schema from a ReflectionProperty.
     *
     * @return array<string, mixed>
     */
    private function buildPropertySchema(ReflectionProperty $prop): array
    {
        $schema = [];

        // Check for #[ApiField] — highest priority
        $apiFieldAttrs = $prop->getAttributes(ApiField::class);
        if ($apiFieldAttrs !== []) {
            /** @var ApiField $apiField */
            $apiField = $apiFieldAttrs[0]->newInstance();

            $schema['type'] = $apiField->type ?? $this->phpTypeToOpenApi($prop);
            if ($apiField->format !== null) {
                $schema['format'] = $apiField->format;
            }
            if ($apiField->description !== null) {
                $schema['description'] = $apiField->description;
            }
            if ($apiField->example !== null) {
                $schema['example'] = $apiField->example;
            }
            if ($apiField->nullable) {
                $schema['nullable'] = true;
            }
            if ($apiField->deprecated) {
                $schema['deprecated'] = true;
            }

            return $schema;
        }

        // Infer from PHP type
        $schema['type'] = $this->phpTypeToOpenApi($prop);

        return $schema;
    }

    /**
     * Infer OpenAPI type from a PHP property's native type.
     */
    private function phpTypeToOpenApi(ReflectionProperty $prop): string
    {
        $type = $prop->getType();
        if ($type === null) {
            return 'string';
        }

        $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : 'string';

        return match ($typeName) {
            'int'             => 'integer',
            'float', 'double' => 'number',
            'bool'            => 'boolean',
            'array'           => 'array',
            'string'          => 'string',
            default           => 'object',
        };
    }

    /**
     * Resolve the JSON:API `type` string from the resource class.
     */
    private function resolveJsonApiType(ReflectionClass $ref): string
    {
        $typeProp = $ref->getProperty('type');
        if ($typeProp->hasDefaultValue()) {
            return (string) $typeProp->getDefaultValue();
        }

        return strtolower($ref->getShortName());
    }

    /**
     * Introspect a method for #[ApiField] annotations on matching class properties.
     *
     * For methods like toAttributes(), we check if the method body references
     * entity properties annotated with #[ApiField].
     *
     * @return array<string, array<string, mixed>>
     */
    private function introspectMethodReturnFields(ReflectionClass $ref, string $methodName): array
    {
        if (!$ref->hasMethod($methodName)) {
            return [];
        }

        $method = $ref->getMethod($methodName);

        // Read the source to find returned array keys
        $filename = $method->getFileName();
        if ($filename === false) {
            return [];
        }

        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();
        if ($startLine === false || $endLine === false) {
            return [];
        }

        $source = file_get_contents($filename);
        if ($source === false) {
            return [];
        }

        $lines = array_slice(explode("\n", $source), $startLine - 1, $endLine - $startLine + 1);
        $body = implode("\n", $lines);

        // Match array keys: 'key' => ...
        $fields = [];
        if (preg_match_all("/['\"]([a-zA-Z_][a-zA-Z0-9_]*)['\"]\\s*=>/", $body, $matches)) {
            foreach ($matches[1] as $key) {
                $fields[$key] = ['type' => 'string'];
            }
        }

        return $fields;
    }

    /**
     * Resolve a schema name from a resource class name.
     */
    private function resolveSchemaName(string $class): string
    {
        $parts = explode('\\', $class);
        return end($parts);
    }
}
