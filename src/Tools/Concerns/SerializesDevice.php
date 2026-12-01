<?php

namespace Platform\MedicalDevices\Tools\Concerns;

use Platform\MedicalDevices\Models\MedicalDevice;

trait SerializesDevice
{
    /** Gerät ohne Token-Hash — nur der Prefix zur Wiedererkennung. */
    protected function serializeDevice(MedicalDevice $d): array
    {
        return [
            'id' => $d->id,
            'uuid' => $d->uuid,
            'name' => $d->name,
            'kind' => $d->kind,
            'manufacturer' => $d->manufacturer,
            'model' => $d->model,
            'definition_code' => $d->definition_code,
            'status' => $d->status,
            'token_prefix' => $d->token_prefix,
            'last_seen_at' => $d->last_seen_at?->toISOString(),
            'team_id' => $d->team_id,
            'created_at' => $d->created_at?->toISOString(),
            'updated_at' => $d->updated_at?->toISOString(),
        ];
    }

    /**
     * Klartext-Token + passender Eintrag für die config.json des lokalen Agents.
     * Der Token ist danach nicht mehr abrufbar (nur Hash gespeichert).
     */
    protected function tokenPayload(MedicalDevice $d, string $plainToken): array
    {
        return [
            'token' => $plainToken,
            'token_notice' => 'Der Token wird nur EINMAL angezeigt. Im Agent (config.json → watches[].token) hinterlegen; bei Verlust per medical-devices.devices.token.POST neu ausstellen.',
            'agent_watch' => [
                'folder' => 'C:\\GDT\\' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $d->name),
                'token' => $plainToken,
                'pattern' => '*.gdt',
            ],
            'agent_base_url' => rtrim((string) config('app.url'), '/'),
        ];
    }
}
