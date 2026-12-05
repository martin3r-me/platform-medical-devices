<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardGetOperations;
use Platform\MedicalDevices\Models\DeviceOrder;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;
use Platform\MedicalDevices\Tools\Concerns\SerializesOrder;

class ListOrdersTool implements ToolContract, ToolMetadataContract
{
    use HasStandardGetOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesOrder;

    public function getName(): string
    {
        return 'medical-devices.orders.GET';
    }

    public function getDescription(): string
    {
        return 'GET /medical-devices/orders - Device worklist ("start test on device", GDT 6302). Status: queued (waiting) → delivered (lying at the device) → completed (result received) | cancelled. Default: only open orders (queued+delivered), oldest first. Params: team_id, device_id, patient_id, status, include_closed (bool), limit/offset (all optional).';
    }

    public function getSchema(): array
    {
        return $this->mergeSchemas(
            $this->getStandardGetSchema(),
            [
                'properties' => [
                    'team_id' => ['type' => 'integer', 'description' => 'Optional: team id. Default: current team from context.'],
                    'device_id' => ['type' => 'integer', 'description' => 'Optional: filter by device.'],
                    'patient_id' => ['type' => 'integer', 'description' => 'Optional: filter by patient.'],
                    'status' => ['type' => 'string', 'enum' => ['queued', 'delivered', 'completed', 'cancelled'], 'description' => 'Optional: filter by status.'],
                    'include_closed' => ['type' => 'boolean', 'description' => 'Optional: also completed/cancelled orders (newest first). Default: false.'],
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

            $query = DeviceOrder::query()->with('device')->where('team_id', $teamId);

            if (!empty($arguments['device_id'])) {
                $query->where('medical_device_id', (int) $arguments['device_id']);
            }
            if (!empty($arguments['patient_id'])) {
                $query->where('patient_id', (int) $arguments['patient_id']);
            }
            if (!empty($arguments['status'])) {
                $query->where('status', $arguments['status']);
            } elseif (empty($arguments['include_closed'])) {
                $query->whereIn('status', [DeviceOrder::S_QUEUED, DeviceOrder::S_DELIVERED]);
            }

            empty($arguments['include_closed']) ? $query->orderBy('id') : $query->orderByDesc('id');

            $result = $this->applyStandardPaginationResult($query, $arguments);

            return ToolResult::success([
                'data' => collect($result['data'])->map(fn (DeviceOrder $o) => $this->serializeOrder($o))->values()->toArray(),
                'pagination' => $result['pagination'] ?? null,
                'team_id' => $teamId,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error loading orders: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => true,
            'category' => 'read',
            'tags' => ['medical-devices', 'orders', 'worklist', 'gdt'],
            'risk_level' => 'safe',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => true,
        ];
    }
}
