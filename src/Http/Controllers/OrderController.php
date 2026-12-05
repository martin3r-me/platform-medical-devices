<?php

namespace Platform\MedicalDevices\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Platform\MedicalDevices\Models\DeviceOrder;
use Platform\MedicalDevices\Models\MedicalDevice;

/**
 * Rückweg für den lokalen Agent (Bearer-Geräte-Token).
 *
 * Der Agent fragt zyklisch, welcher Auftrag gerade am Gerät liegen soll, und gleicht seine
 * Eingabedatei damit ab: anderer Auftrag → Datei schreiben; kein Auftrag mehr → seine Datei
 * entfernen (abgebrochen). Nach dem Schreiben meldet er "delivered".
 */
class OrderController extends Controller
{
    public function current(Request $request)
    {
        /** @var MedicalDevice $device */
        $device = $request->attributes->get('medical_device');

        $order = DeviceOrder::activeFor($device->id);
        if (!$order || !$order->gdt) {
            return response()->json(['order' => null]);
        }

        return response()->json(['order' => [
            'uuid'    => $order->uuid,
            'status'  => $order->status,
            'gdt_b64' => $order->gdt,   // ISO-8859-1-Bytes, base64
        ]]);
    }

    public function delivered(Request $request, string $uuid)
    {
        /** @var MedicalDevice $device */
        $device = $request->attributes->get('medical_device');

        $order = DeviceOrder::where('medical_device_id', $device->id)->where('uuid', $uuid)->first();
        if (!$order) {
            return response()->json(['error' => 'not_found'], 404);
        }
        if ($order->status === DeviceOrder::S_QUEUED) {
            $order->update(['status' => DeviceOrder::S_DELIVERED, 'delivered_at' => now()]);
        }

        return response()->json(['ok' => true, 'status' => $order->status]);
    }
}
