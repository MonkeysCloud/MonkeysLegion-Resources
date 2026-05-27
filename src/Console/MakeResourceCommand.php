<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources\Console;

use MonkeysLegion\Cli\Console\Attributes\Command as CommandAttr;
use MonkeysLegion\Cli\Console\Command;

/**
 * Generate an API resource class.
 *
 * Supports both property-hook (PHP 8.4) and JSON:API variants.
 * Auto-reads entity properties to generate `#[Expose]` fields.
 *
 * Usage:
 *   php ml make:resource UserResource
 *   php ml make:resource UserResource --entity=User
 *   php ml make:resource UserResource --json-api
 *   php ml make:resource UserResource --collection
 */
#[CommandAttr('make:resource', 'Generate an API resource class')]
final class MakeResourceCommand extends Command
{
    use \MonkeysLegion\Cli\Command\MakerHelpers;
    protected function handle(): int
    {
        $input = $this->argument(0) ?? $this->ask('Resource name (e.g., UserResource):');
        $name = $this->ensureSuffix($this->toPascalCase($input), 'Resource');

        if (!preg_match('/^[A-Z][A-Za-z0-9]+Resource$/', $name)) {
            $this->error('Invalid name — must be PascalCase ending with "Resource".');
            return self::FAILURE;
        }

        $entityName = $this->option('entity')
            ?? $this->removeSuffix($name, 'Resource');

        $isJsonApi = $this->hasOption('json-api');
        $isCollection = $this->hasOption('collection');

        $dir = function_exists('base_path') ? base_path('app/Resource') : 'app/Resource';
        $file = "{$dir}/{$name}.php";

        if (!is_dir($dir)) {
            mkdir($dir, 0o755, true);
        }

        if (is_file($file)) {
            $this->comment("Resource already exists: {$file}");
            return self::SUCCESS;
        }

        // Try to read entity properties for auto-generation
        $fields = $this->introspectEntity($entityName);

        $stub = $isJsonApi
            ? $this->generateJsonApiStub($name, $entityName, $fields)
            : $this->generateJsonResourceStub($name, $entityName, $fields);

        file_put_contents($file, $stub);
        $this->info("✅ Created resource: {$file}");

        if ($isCollection) {
            $collectionName = $this->removeSuffix($name, 'Resource') . 'Collection';
            $collectionFile = "{$dir}/{$collectionName}.php";

            if (!is_file($collectionFile)) {
                $collectionStub = $this->generateCollectionStub($collectionName, $name);
                file_put_contents($collectionFile, $collectionStub);
                $this->info("✅ Created collection: {$collectionFile}");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Generate a property-hook based JsonResource stub.
     *
     * @param list<array{name: string, type: string}> $fields
     */
    private function generateJsonResourceStub(string $name, string $entity, array $fields): string
    {
        $fieldLines = '';
        $hiddenFields = ['password', 'remember_token', 'secret'];

        foreach ($fields as $field) {
            $attrName = $field['name'];

            if (in_array($attrName, $hiddenFields, true)) {
                $fieldLines .= <<<PHP

                        #[Hidden]
                        public {$field['type']} \${$attrName} {
                            get => \$this->entity->{$attrName};
                        }

                    PHP;
            } else {
                $fieldLines .= <<<PHP

                        #[Expose]
                        public {$field['type']} \${$attrName} {
                            get => \$this->entity->{$attrName};
                        }

                    PHP;
            }
        }

        if ($fieldLines === '') {
            $fieldLines = <<<'PHP'

                    // Define your fields here using property hooks:
                    //
                    // #[Expose]
                    // public string $name {
                    //     get => $this->entity->name;
                    // }
                    //
                    // Or override toFields() for the classic approach:
                    //
                    // protected function toFields(): array
                    // {
                    //     return [
                    //         'name' => $this->entity->name,
                    //     ];
                    // }

                PHP;
        }

        return <<<PHP
            <?php
            declare(strict_types=1);

            namespace App\\Resource;

            use MonkeysLegion\\Resources\\JsonResource;
            use MonkeysLegion\\Resources\\Attributes\\Computed;
            use MonkeysLegion\\Resources\\Attributes\\Expose;
            use MonkeysLegion\\Resources\\Attributes\\Groups;
            use MonkeysLegion\\Resources\\Attributes\\Hidden;
            use App\\Entity\\{$entity};

            /**
             * API resource for {$entity} entity.
             */
            final class {$name} extends JsonResource
            {
            {$fieldLines}}
            PHP;
    }

    /**
     * Generate a JSON:API resource stub.
     *
     * @param list<array{name: string, type: string}> $fields
     */
    private function generateJsonApiStub(string $name, string $entity, array $fields): string
    {
        $type = strtolower($entity) . 's';

        $attrLines = '';
        $hiddenFields = ['password', 'remember_token', 'secret'];

        foreach ($fields as $field) {
            if (in_array($field['name'], $hiddenFields, true)) {
                continue;
            }
            if ($field['name'] === 'id') {
                continue;
            }
            $attrLines .= "            '{$field['name']}' => \$entity->{$field['name']},\n";
        }

        if ($attrLines === '') {
            $attrLines = "            // 'name' => \$entity->name,\n";
        }

        return <<<PHP
            <?php
            declare(strict_types=1);

            namespace App\\Resource;

            use MonkeysLegion\\Resources\\JsonApiResource;
            use App\\Entity\\{$entity};

            /**
             * JSON:API resource for {$entity} entity.
             */
            final class {$name} extends JsonApiResource
            {
                protected string \$type = '{$type}';

                /**
                 * @param {$entity} \$entity
                 */
                protected function toAttributes(object \$entity): array
                {
                    return [
            {$attrLines}        ];
                }

                protected function toRelationships(object \$entity): array
                {
                    return [];
                }

                protected function toLinks(object \$entity): array
                {
                    return [
                        'self' => "/api/v2/{$type}/{\$entity->id}",
                    ];
                }
            }
            PHP;
    }

    /**
     * Generate a custom collection stub.
     */
    private function generateCollectionStub(string $collectionName, string $resourceName): string
    {
        return <<<PHP
            <?php
            declare(strict_types=1);

            namespace App\\Resource;

            use MonkeysLegion\\Resources\\ResourceCollection;

            /**
             * Custom collection for {$resourceName}.
             *
             * Override toArray() or toResponse() for collection-level
             * transformations, e.g. aggregation summaries.
             */
            final class {$collectionName} extends ResourceCollection
            {
                // Add custom collection methods here
            }
            PHP;
    }

    /**
     * Try to introspect entity properties via reflection.
     *
     * @return list<array{name: string, type: string}>
     */
    private function introspectEntity(string $entityName): array
    {
        $fqcn = "App\\Entity\\{$entityName}";
        if (!class_exists($fqcn)) {
            return [];
        }

        $ref = new \ReflectionClass($fqcn);
        $fields = [];

        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            $type = $prop->getType();
            $typeName = 'mixed';

            if ($type instanceof \ReflectionNamedType) {
                $typeName = $type->getName();

                // Skip complex types for property hooks
                if (!in_array($typeName, ['string', 'int', 'float', 'bool', 'array'], true)) {
                    if ($typeName === \DateTimeImmutable::class || $typeName === \DateTime::class) {
                        $typeName = 'string'; // Will format in hook
                    } else {
                        continue;
                    }
                }
            }

            $fields[] = [
                'name' => $prop->getName(),
                'type' => $typeName,
            ];
        }

        return $fields;
    }

}
