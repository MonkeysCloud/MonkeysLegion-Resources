<?php
declare(strict_types=1);

/**
 * MonkeysLegion Framework — Resources Package
 *
 * @copyright 2026 MonkeysCloud Team
 * @license   MIT
 */

namespace MonkeysLegion\Resources;

use MonkeysLegion\DI\ContainerBuilder;
use MonkeysLegion\DI\Contracts\ServiceProviderInterface;
use MonkeysLegion\OpenApi\OpenApiGenerator;
use MonkeysLegion\Resources\Bridge\SerializerBridge;
use MonkeysLegion\Resources\OpenApi\ResourceSchemaGenerator;
use MonkeysLegion\Serializer\Contracts\SerializerInterface;

/**
 * Registers resource services with the DI container.
 */
final class ResourceServiceProvider implements ServiceProviderInterface
{
    public function register(ContainerBuilder $builder): void
    {
        // OpenAPI schema generator — wired to the OpenApiGenerator
        $builder->set(
            ResourceSchemaGenerator::class,
            fn(OpenApiGenerator $openApi) => new ResourceSchemaGenerator($openApi),
        );

        // Serializer bridge — depends on SerializerInterface
        $builder->set(
            SerializerBridge::class,
            fn(SerializerInterface $serializer) => new SerializerBridge($serializer),
        );
    }
}
