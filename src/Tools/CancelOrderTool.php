<?php

namespace Platform\MedicalDevices\Tools;

use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Core\Tools\Concerns\HasStandardizedWriteOperations;
use Platform\MedicalDevices\Models\DeviceOrder;
use Platform\MedicalDevices\Tools\Concerns\ResolvesMedicalDevicesTeam;
use Platform\MedicalDevices\Tools\Concerns\SerializesOrder;

class CancelOrderTool implements ToolContract, ToolMetadataContract
{
    use HasStandardizedWriteOperations;
    use ResolvesMedicalDevicesTeam;
    use SerializesOrder;

    public function getName(): string
    {
        return 'medical-devices.orders.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /medical-devices/orders - Cancels an open order (patient did not show up, wrong patient …). If its input file is still waiting at the device, the agent removes it and hands over the next order. REQUIRED: order_id.';
    }

    public function getSchema(): array
    {
        return $this->mergeWriteSchema([
            'properties' => [
                'team_id' => ['type' => 'integer', 'description' => 'Optional: team id. Default: current team from context.'],
                'order_id' => ['type' => 'integer', 'description' => 'Order id (REQUIRED), see medical-devices.orders.GET.'],
            ],
            'required' => ['order_id'],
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

            $order = DeviceOrder::query()->with('device')->where('team_id', $teamId)->find((int) ($arguments['order_id'] ?? 0));
            if (!$order) {
                return ToolResult::error('NOT_FOUND', 'Order not found (or no access). Use medical-devices.orders.GET.');
            }
            if (!$order->isOpen()) {
                return ToolResult::error('VALIDATION_ERROR', "Order is already {$order->status}.");
            }

            $order->cancel();

            return ToolResult::success(array_merge($this->serializeOrder($order), [
                'message' => 'Order cancelled.',
            ]));
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Error cancelling order: ' . $e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return [
            'read_only' => false,
            'category' => 'action',
            'tags' => ['medical-devices', 'orders', 'worklist', 'cancel'],
            'risk_level' => 'write',
            'requires_auth' => true,
            'requires_team' => true,
            'idempotent' => false,
        ];
    }
}
