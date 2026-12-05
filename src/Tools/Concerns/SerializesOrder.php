<?php

namespace Platform\MedicalDevices\Tools\Concerns;

use Platform\MedicalDevices\Models\DeviceOrder;

trait SerializesOrder
{
    /** Auftrag ohne Eingabedatei (die geht nur an den Agent). */
    protected function serializeOrder(DeviceOrder $o): array
    {
        return [
            'id' => $o->id,
            'uuid' => $o->uuid,
            'medical_device_id' => $o->medical_device_id,
            'device_name' => $o->device?->name,
            'patient_id' => $o->patient_id,
            'patient_name' => $o->patient_name,
            'patient_number' => $o->patient_number,
            'status' => $o->status,
            'test_method' => $o->test_method,
            'device_reading_id' => $o->device_reading_id,
            'delivered_at' => $o->delivered_at?->toIso8601String(),
            'completed_at' => $o->completed_at?->toIso8601String(),
            'cancelled_at' => $o->cancelled_at?->toIso8601String(),
            'created_at' => $o->created_at?->toIso8601String(),
        ];
    }
}
