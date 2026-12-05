<?php

namespace Platform\MedicalDevices\Livewire\Worklist;

use Livewire\Component;
use Platform\MedicalDevices\Models\DeviceOrder;
use Platform\MedicalDevices\Models\MedicalDevice;
use Platform\MedicalDevices\Services\DeviceOrderService;

/**
 * Warteliste "Test am Gerät starten": Patienten je Gerät einreihen. Der Agent gibt immer nur
 * einen an das Gerät; das Ergebnis schließt den Auftrag und der nächste rückt nach.
 */
class Index extends Component
{
    public ?int $deviceId = null;
    public ?int $patientId = null;

    public ?string $flash = null;
    public ?string $flashType = null;

    public function queue(DeviceOrderService $orders): void
    {
        $teamId = (int) auth()->user()?->currentTeam?->id;

        $device = MedicalDevice::where('team_id', $teamId)->find((int) $this->deviceId);
        if (!$device || !$device->isActive()) {
            $this->setFlash('Bitte ein aktives Gerät wählen.', 'error');
            return;
        }
        $patient = $orders->findPatient($teamId, (int) $this->patientId);
        if (!$patient) {
            $this->setFlash('Bitte einen Patienten wählen.', 'error');
            return;
        }

        $order = $orders->queue($device, $patient, auth()->id());
        $this->patientId = null;
        $this->setFlash(
            $order->wasRecentlyCreated ? 'Auf die Warteliste gesetzt.' : 'Patient steht schon auf der Warteliste dieses Geräts.',
            $order->wasRecentlyCreated ? 'success' : 'error'
        );
    }

    public function cancel(int $id): void
    {
        $order = DeviceOrder::where('team_id', auth()->user()?->currentTeam?->id)->find($id);
        if ($order && $order->isOpen()) {
            $order->cancel();
        }
    }

    protected function setFlash(string $msg, string $type): void
    {
        $this->flash = $msg;
        $this->flashType = $type;
    }

    /** Patienten des Teams als Dropdown-Optionen. */
    protected function patientOptions(int $teamId): array
    {
        $cls = '\Platform\Patient\Models\Patient';
        if (!class_exists($cls)) {
            return [];
        }
        return $cls::where('team_id', $teamId)
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'birth_date'])
            ->map(function ($p) {
                $name = trim(($p->last_name ?? '') . ', ' . ($p->first_name ?? ''), ', ');
                $dob  = $p->birth_date ? ' (' . \Illuminate\Support\Carbon::parse($p->birth_date)->format('d.m.Y') . ')' : '';
                return ['value' => $p->id, 'label' => ($name !== '' ? $name : 'Patient #' . $p->id) . $dob];
            })->all();
    }

    public function render()
    {
        $teamId = (int) auth()->user()?->currentTeam?->id;

        $devices = MedicalDevice::where('team_id', $teamId)->where('status', 'active')->orderBy('name')->get();
        if ($this->deviceId === null && $devices->count() === 1) {
            $this->deviceId = $devices->first()->id;
        }

        $open = DeviceOrder::with('device')
            ->where('team_id', $teamId)
            ->whereIn('status', [DeviceOrder::S_QUEUED, DeviceOrder::S_DELIVERED])
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [DeviceOrder::S_DELIVERED])
            ->orderBy('id')
            ->get()
            ->groupBy('medical_device_id');

        $closed = DeviceOrder::with('device')
            ->where('team_id', $teamId)
            ->whereIn('status', [DeviceOrder::S_COMPLETED, DeviceOrder::S_CANCELLED])
            ->orderByDesc('id')->limit(20)->get();

        return view('medical-devices::livewire.worklist.index', [
            'devices'        => $devices,
            'deviceOptions'  => $devices->map(fn ($d) => ['value' => $d->id, 'label' => $d->name])->all(),
            'patientOptions' => $this->patientOptions($teamId),
            'open'           => $open,
            'closed'         => $closed,
        ])->layout('platform::layouts.app');
    }
}
