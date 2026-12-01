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

class UpdateDeviceTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesDevice;

    private const LIMITS = ['name' => 191, 'kind' => 64, 'definition_code' => 64, 'manufacturer' => 191, 'model' => 191];

    public function getName(): string
    {
        return 'medical-devices.devices.PUT';
    }

    public function getDescription(): string
    {
        return 'PUT /medical-devices/devices - Updates a medical device. REQUIRED: device_id. Optional: name, kind, definition_code, manufacturer, model, status (active|disabled — disabled devices are rejected at the GDT ingest). Empty string clears an optional field.';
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
                'name' => ['type' => 'string', 'description' => 'Optional: new name.'],
                'kind' => ['type' => 'string', 'description' => 'Optional: kind, e.g. "audiometry".'],
                'definition_code' => ['type' => 'string', 'description' => 'Optional: core observation definition code.'],
                'manufacturer' => ['type' => 'string', 'description' => 'Optional: manufacturer.'],
                'model' => ['type' => 'string', 'description' => 'Optional: model.'],
                'status' => [
                    'type' => 'string',
                    'enum' => ['active', 'disabled'],
                    'description' => 'Optional: active|disabled.',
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

            $updates = [];
            foreach (self::LIMITS as $field => $max) {
                if (!array_key_exists($field, $arguments)) {
                    continue;
                }
                $v = trim((string) $arguments[$field]);
                if (mb_strlen($v) > $max) {
                    return ToolResult::error('VALIDATION_ERROR', "{$field} must be at most {$max} chars.");
                }
                if ($field === 'name' && $v === '') {
                    return ToolResult::error('VALIDATION_ERROR', 'name must not be empty.');
                }
                $updates[$field] = $v === '' ? null : $v;
            }
            if (array_key_exists('status', $arguments)) {
                if (!in_array($arguments['status'], ['active', 'disabled'], true)) {
                    return ToolResult::error('VALIDATION_ERROR', 'status must be active or disabled.');
                }
                $updates['status'] = $arguments['status'];
            }

            if ($updates) {
                $device->update($updates);
            }

            return ToolResult::success(array_merge(
                $this->serializeDevice($device->fresh()),
                ['message' => "Device '{$device->name}' updated."]
            ));
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error updating device: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'devices', 'update'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => true,
        ];
    }
}
