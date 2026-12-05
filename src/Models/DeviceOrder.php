<?php

namespace Platform\MedicalDevices\Models;

use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

/**
 * Ein Auftrag "Test am Gerät starten" (GDT 6302) in der Warteliste eines Geräts.
 * Der Agent holt immer nur den aktiven ab (siehe forDevice()).
 */
class DeviceOrder extends Model
{
    public const S_QUEUED    = 'queued';
    public const S_DELIVERED = 'delivered';
    public const S_COMPLETED = 'completed';
    public const S_CANCELLED = 'cancelled';

    protected $fillable = [
        'uuid', 'team_id', 'medical_device_id', 'patient_id', 'status',
        'patient_number', 'gdt', 'patient_name', 'test_method',
        'device_reading_id', 'delivered_at', 'completed_at', 'cancelled_at',
        'created_by_user_id',
    ];

    protected $casts = [
        'gdt'          => 'encrypted',
        'patient_name' => 'encrypted',
        'delivered_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (DeviceOrder $o) {
            $o->uuid ??= Uuid::uuid7()->toString();
            $o->status ??= self::S_QUEUED;
        });
    }

    public function device()
    {
        return $this->belongsTo(MedicalDevice::class, 'medical_device_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::S_QUEUED, self::S_DELIVERED], true);
    }

    /**
     * Der Auftrag, der gerade am Gerät liegen soll: ein bereits zugestellter (wartet auf das
     * Ergebnis), sonst der älteste wartende. Immer nur einer — das Gerät kennt nur eine Datei.
     */
    public static function activeFor(int $deviceId): ?self
    {
        return static::where('medical_device_id', $deviceId)
            ->whereIn('status', [self::S_DELIVERED, self::S_QUEUED])
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [self::S_DELIVERED])
            ->orderBy('id')
            ->first();
    }

    public function complete(?int $readingId): void
    {
        $this->status = self::S_COMPLETED;
        $this->completed_at = now();
        $this->device_reading_id = $readingId;
        $this->stripPii();
    }

    public function cancel(): void
    {
        $this->status = self::S_CANCELLED;
        $this->cancelled_at = now();
        $this->stripPii();
    }

    /** Erledigt/abgebrochen: Eingabedatei + Name weg, Patienten-Referenz bleibt. */
    protected function stripPii(): void
    {
        $this->gdt = null;
        $this->patient_name = null;
        $this->save();
    }
}
