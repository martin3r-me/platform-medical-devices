<?php

/**
 * Medizinische Messgeräte — Geräte-Token-API (Prefix /api/medical-devices).
 * Bearer = Geräte-Token (medical-devices.device.token-Middleware löst Gerät + Team auf).
 *
 * Ziel des lokalen Windows-Agents: er beobachtet je Geräte-Ordner GDT-Dateien und POSTet
 * die ROHE Datei hierher. Alles Weitere (parsen, matchen, strippen, bestätigen) macht nodera.
 */

use Platform\MedicalDevices\Http\Controllers\IngestController;
use Platform\MedicalDevices\Http\Controllers\OrderController;

Route::post('/ingest', [IngestController::class, 'ingest'])->name('medical-devices.api.ingest');
Route::get('/ping', [IngestController::class, 'ping'])->name('medical-devices.api.ping');

// Rückweg: welcher Auftrag (GDT 6302) soll gerade am Gerät liegen? + Zustellung bestätigen.
Route::get('/orders/current', [OrderController::class, 'current'])->name('medical-devices.api.orders.current');
Route::post('/orders/{uuid}/delivered', [OrderController::class, 'delivered'])->name('medical-devices.api.orders.delivered');
