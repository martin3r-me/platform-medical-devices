<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardGetOperations;
use Platform\MedicalDevices\Models\MedicalDevice;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;
use Platform\MedicalDevices\Tools\Concerns\SerializesDevice;

class ListDevicesTool implements ToolContract, ToolMetadataContract
{
    use HasStandardGetOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesDevice;

    public function getName(): string
    {
        return 'medical-devices.devices.GET';
    }

    public function getDescription(): string
    {
        return 'GET /medical-devices/devices - Lists medical measuring devices (audiometer, vision test, blood pressure …) of the team incl. status and last_seen_at (last agent contact). Tokens are never returned. Params: team_id, status (active|disabled), kind, search/sort/limit/offset (all optional).';
    }

    public function getSchema(): array
    {
        return $this->mergeSchemas(
            $this->getStandardGetSchema(),
            [
                'properties' => [
                    'team_id' => [
                        'type' => 'integer',
                        'description' => 'Optional: team id. Default: current team from context.',
                    ],
                    'status' => [
                        'type' => 'string',
                        'enum' => ['active', 'disabled'],
                        'description' => 'Optional: filter by status.',
                    ],
                    'kind' => [
                        'type' => 'string',
                        'description' => 'Optional: filter by kind, e.g. "audiometry".',
                    ],
                ],
            ]
        );
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        try {
            $resolved = $this->resolveTeam($arguments, $context);
            if ($resolved['error']) {
                return $resolved['error'];
            }
            $teamId = (int) $resolved['team_id'];

            $query = MedicalDevice::query()->where('team_id', $teamId);

            if (!empty($arguments['status'])) {
                $query->where('status', $arguments['status']);
            }
            if (!empty($arguments['kind'])) {
                $query->where('kind', $arguments['kind']);
            }

            $this->applyStandardFilters($query, $arguments, [
                'status', 'kind', 'definition_code', 'last_seen_at', 'created_at', 'updated_at',
            ]);
            $this->applyStandardSearch($query, $arguments, ['name', 'kind', 'manufacturer', 'model', 'definition_code']);
            $this->applyStandardSort($query, $arguments, [
                'name', 'kind', 'status', 'last_seen_at', 'created_at', 'updated_at',
            ], 'name', 'asc');

            $result = $this->applyStandardPaginationResult($query, $arguments);

            $data = collect($result['data'])->map(fn (MedicalDevice $d) => $this->serializeDevice($d))->values()->toArray();

            return ToolResult::success([
                'data' => $data,
                'pagination' => $result['pagination'] ?? null,
                'team_id' => $teamId,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error loading devices: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => true,
            'category' => 'read',
            'tags' => ['medical-devices', 'devices', 'list'],
            'risk_level' => 'safe',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => true,
        ];
    }
}
