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

class CreateDeviceTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesDevice;

    public function getName(): string
    {
        return 'medical-devices.devices.POST';
    }

    public function getDescription(): string
    {
        return 'POST /medical-devices/devices - Registers a medical measuring device and issues its device token (shown ONCE in the response, incl. a ready-made watches[] entry for the local agent config.json). REQUIRED: name. Optional: kind (e.g. "audiometry"), definition_code (core definition, see medical-devices.definitions.GET), manufacturer, model.';
    }

    public function getSchema(): array
    {
        return $this->mergeWriteSchema([
            'properties' => [
                'team_id' => [
                    'type' => 'integer',
                    'description' => 'Optional: team id. Default: current team from context.',
                ],
                'name' => [
                    'type' => 'string',
                    'description' => 'Device name, e.g. "Audiometer Raum 2" (REQUIRED).',
                ],
                'kind' => [
                    'type' => 'string',
                    'description' => 'Optional: kind, e.g. "audiometry", "vision", "blood_pressure", "spirometry".',
                ],
                'definition_code' => [
                    'type' => 'string',
                    'description' => 'Optional: core observation definition code (LOINC/local) this device feeds.',
                ],
                'manufacturer' => [
                    'type' => 'string',
                    'description' => 'Optional: manufacturer.',
                ],
                'model' => [
                    'type' => 'string',
                    'description' => 'Optional: model.',
                ],
            ],
            'required' => ['name'],
        ]);
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        try {
            if (!$context->user) {
                return ToolResult::error('AUTH_ERROR', 'No user in context.');
            }

            $resolved = $this->resolveTeam($arguments, $context);
            if ($resolved['error']) {
                return $resolved['error'];
            }
            $teamId = (int) $resolved['team_id'];

            $name = trim((string) ($arguments['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 191) {
                return ToolResult::error('VALIDATION_ERROR', 'name is required (max 191 chars).');
            }
            foreach (['kind' => 64, 'definition_code' => 64, 'manufacturer' => 191, 'model' => 191] as $field => $max) {
                if (isset($arguments[$field]) && mb_strlen((string) $arguments[$field]) > $max) {
                    return ToolResult::error('VALIDATION_ERROR', "{$field} must be at most {$max} chars.");
                }
            }

            $device = MedicalDevice::create([
                'team_id' => $teamId,
                'name' => $name,
                'kind' => $this->nullable($arguments, 'kind'),
                'definition_code' => $this->nullable($arguments, 'definition_code'),
                'manufacturer' => $this->nullable($arguments, 'manufacturer'),
                'model' => $this->nullable($arguments, 'model'),
                'created_by_user_id' => $context->user->id,
            ]);

            $plain = $device->issueToken();

            return ToolResult::success(array_merge(
                $this->serializeDevice($device->fresh()),
                $this->tokenPayload($device, $plain),
                ['message' => "Device '{$device->name}' registered."]
            ));
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error creating device: ' . $e->getMessage());
        }
    }

    private function nullable(array $arguments, string $key): ?string
    {
        $v = trim((string) ($arguments[$key] ?? ''));
        return $v === '' ? null : $v;
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'devices', 'create', 'token'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => false,
        ];
    }
}
