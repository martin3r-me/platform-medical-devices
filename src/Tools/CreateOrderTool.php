<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardizedWriteOperations;
use Platform\MedicalDevices\Models\MedicalDevice;
use Platform\MedicalDevices\Services\DeviceOrderService;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;
use Platform\MedicalDevices\Tools\Concerns\SerializesOrder;

class CreateOrderTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesOrder;

    public function getName(): string
    {
        return 'medical-devices.orders.POST';
    }

    public function getDescription(): string
    {
        return 'POST /medical-devices/orders - "Start test on device": puts a patient on the worklist of a device (GDT 6302 with patient master data). The local agent hands over ONE order at a time; the device result (6310) is matched back to the patient automatically and closes the order. An already open order for the same patient+device is returned instead of a duplicate. REQUIRED: device_id, patient_id.';
    }

    public function getSchema(): array
    {
        return $this->mergeWriteSchema([
            'properties' => [
                'team_id' => ['type' => 'integer', 'description' => 'Optional: team id. Default: current team from context.'],
                'device_id' => ['type' => 'integer', 'description' => 'Device id (REQUIRED), see medical-devices.devices.GET.'],
                'patient_id' => ['type' => 'integer', 'description' => 'Patient id (REQUIRED).'],
            ],
            'required' => ['device_id', 'patient_id'],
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
            if (!$device->isActive()) {
                return ToolResult::error('VALIDATION_ERROR', 'Device is disabled.');
            }

            $service = app(DeviceOrderService::class);
            $patient = $service->findPatient($teamId, (int) ($arguments['patient_id'] ?? 0));
            if (!$patient) {
                return ToolResult::error('NOT_FOUND', 'Patient not found in this team.');
            }

            $order = $service->queue($device, $patient, $context->user?->id);
            $ahead = $order->wasRecentlyCreated
                ? \Platform\MedicalDevices\Models\DeviceOrder::where('medical_device_id', $device->id)
                    ->whereIn('status', ['queued', 'delivered'])->where('id', '<', $order->id)->count()
                : null;

            return ToolResult::success(array_merge($this->serializeOrder($order->load('device')), [
                'already_queued' => !$order->wasRecentlyCreated,
                'orders_ahead' => $ahead,
                'message' => $order->wasRecentlyCreated
                    ? "Patient queued on '{$device->name}'" . ($ahead ? " ({$ahead} ahead)." : ' (next up).')
                    : "Patient already has an open order on '{$device->name}'.",
            ]));
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error creating order: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'orders', 'worklist', 'gdt'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => true,
        ];
    }
}
