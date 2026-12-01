<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\MedicalDevices\Services\CoreObservationClient;

class ListDefinitionsTool implements ToolContract, ToolMetadataContract
{
    public function getName(): string
    {
        return 'medical-devices.definitions.GET';
    }

    public function getDescription(): string
    {
        return 'GET /medical-devices/definitions - Lists the observation definitions (LOINC/local codes, units) available in the sovra core. Use the "code" as definition_code when registering a device. Empty if the core connection is not configured.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        try {
            $client = app(CoreObservationClient::class);

            return ToolResult::success([
                'core_configured' => $client->isConfigured(),
                'definitions' => array_values($client->definitions()),
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error loading definitions: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => true,
            'category' => 'read',
            'tags' => ['medical-devices', 'definitions', 'core'],
            'risk_level' => 'safe',
            'requires_auth' => true,
            'requires_team' => false,
            'idempotent' => true,
        ];
    }
}
