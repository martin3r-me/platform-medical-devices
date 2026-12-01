<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardizedWriteOperations;
use Platform\MedicalDevices\Models\MedicalDevice;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;
use Platform\MedicalDevices\Tools\Concerns\SerializesDevice;

class RotateDeviceTokenTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesDevice;

    public function getName(): string
    {
        return 'medical-devices.devices.token.POST';
    }

    public function getDescription(): string
    {
        return 'POST /medical-devices/devices/token - Issues a NEW device token (the old one stops working immediately — the local agent must be updated). The plain token is shown ONCE in the response. REQUIRED: device_id.';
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

            $device = MedicalDevice::query()->where('team_id', $teamId)->find((int) ($arguments['device_id'] ?? 0));
            if (!$device) {
                return ToolResult::error('NOT_FOUND', 'Device not found (or no access). Use medical-devices.devices.GET.');
            }

            $plain = $device->issueToken();

            return ToolResult::success(array_merge(
                $this->serializeDevice($device->fresh()),
                $this->tokenPayload($device, $plain),
                ['message' => "New token issued for '{$device->name}'. The previous token is invalid."]
            ));
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error rotating token: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'devices', 'token'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => false,
        ];
    }
}
