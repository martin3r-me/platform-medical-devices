<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardizedWriteOperations;
use Platform\MedicalDevices\Models\MedicalDevice;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;

class DeleteDeviceTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;

    public function getName(): string
    {
        return 'medical-devices.devices.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /medical-devices/devices - Deletes a medical device (soft-delete); its token stops working. Prefer status=disabled via medical-devices.devices.PUT to pause a device. REQUIRED: device_id.';
    }

    public function getSchema(): array
    {
        return $this->mergeWriteSchema([
            'properties' => [
                'team_id' => [
                    'type' => 'integer',
                    'description' => 'Optional: team id. Default: current team from context.',
                ],
                'device_id' => [
                    'type' => 'integer',
                    'description' => 'Id of the device (REQUIRED).',
                ],
            ],
            'required' => ['device_id'],
        ]);
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        try {
            $resolved = $this->resolveTeam($arguments, $context);
            if ($resolved['error']) {
                return $resolved['error'];
            }
            $teamId = (int) $resolved['team_id'];

            $deviceId = (int) ($arguments['device_id'] ?? 0);
            $device = MedicalDevice::query()->where('team_id', $teamId)->find($deviceId);
            if (!$device) {
                return ToolResult::error('NOT_FOUND', 'Device not found (or no access). Use medical-devices.devices.GET.');
            }

            $name = $device->name;
            $device->delete();

            return ToolResult::success([
                'id' => $deviceId,
                'message' => "Device '{$name}' deleted.",
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error deleting device: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'devices', 'delete'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => false,
        ];
    }
}
