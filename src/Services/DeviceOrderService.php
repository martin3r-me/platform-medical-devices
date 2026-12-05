<?php

namespace Platform\MedicalDevices\Services;

use Platform\MedicalDevices\Models\DeviceOrder;
use Platform\MedicalDevices\Models\MedicalDevice;

/**
 * Rückweg: Patient → Warteliste eines Geräts (GDT 6302) und Abschluss über das Ergebnis.
 *
 * Cross-Modul-Zugriff auf Patient bewusst lose (FQCN + class_exists).
 */
class DeviceOrderService
{
    public function __construct(protected GdtWriter $writer) {}

    /**
     * Patient auf die Warteliste des Geräts setzen. Liegt für diesen Patienten an diesem Gerät
     * schon ein offener Auftrag, wird dieser zurückgegeben (kein Doppel-Eintrag).
     */
    public function queue(MedicalDevice $device, object $patient, ?int $userId = null): DeviceOrder
    {
        $existing = DeviceOrder::where('medical_device_id', $device->id)
            ->where('patient_id', $patient->id)
            ->whereIn('status', [DeviceOrder::S_QUEUED, DeviceOrder::S_DELIVERED])
            ->first();
        if ($existing) {
            return $existing;
        }

        $number = $this->patientNumber($patient);
        $gdt = $this->writer->newExamination([
            'number'     => $number,
            'last_name'  => $patient->last_name ?? null,
            'first_name' => $patient->first_name ?? null,
            'birth_date' => $patient->birth_date ? (string) $patient->birth_date : null,
            'gender'     => $patient->gender ?? null,
        ], [
            'receiver'    => config('medical-devices.orders.receiver'),
            'sender'      => config('medical-devices.orders.sender', 'SOVRA'),
            'test_method' => $this->testMethod($device),
        ]);

        return DeviceOrder::create([
            'team_id'            => $device->team_id,
            'medical_device_id'  => $device->id,
            'patient_id'         => $patient->id,
            'patient_number'     => $number,
            'gdt'                => base64_encode($gdt),
            'patient_name'       => trim(($patient->last_name ?? '') . ', ' . ($patient->first_name ?? ''), ', ') ?: null,
            'test_method'        => $this->testMethod($device),
            'created_by_user_id' => $userId,
        ]);
    }

    /**
     * Ein eingegangenes Ergebnis gegen den offenen Auftrag des Geräts prüfen.
     * Passt die zurückgegebene Patientennummer, ist der Auftrag erledigt.
     */
    public function matchResult(MedicalDevice $device, ?string $patientNumber): ?DeviceOrder
    {
        if ($patientNumber === null || $patientNumber === '') {
            return null;
        }
        return DeviceOrder::where('medical_device_id', $device->id)
            ->whereIn('status', [DeviceOrder::S_DELIVERED, DeviceOrder::S_QUEUED])
            ->where('patient_number', $patientNumber)
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [DeviceOrder::S_DELIVERED])
            ->orderBy('id')
            ->first();
    }

    /**
     * 3000 = Labor-Nummer des Patienten (damit klappt auch das bisherige Matching), sonst
     * eine stabile nodera-Nummer. Max. 15 Zeichen (GDT).
     */
    protected function patientNumber(object $patient): string
    {
        $lab = trim((string) ($patient->lab_number ?? ''));
        if ($lab !== '' && mb_strlen($lab) <= 15) {
            return $lab;
        }
        return 'N' . $patient->id;
    }

    /** 8402 je Geräteart (konfigurierbar), z.B. audiometry → AUDI. */
    protected function testMethod(MedicalDevice $device): ?string
    {
        $map = (array) config('medical-devices.orders.test_methods', []);
        return $map[$device->kind] ?? null;
    }

    public function findPatient(int $teamId, int $patientId): ?object
    {
        $cls = '\Platform\Patient\Models\Patient';
        if (!class_exists($cls) || $patientId <= 0) {
            return null;
        }
        return $cls::where('team_id', $teamId)->find($patientId);
    }
}
