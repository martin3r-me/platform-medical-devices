<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * device_orders — der Rückweg / die Warteliste je Gerät.
 *
 * "Test am Gerät starten": nodera legt einen Auftrag (GDT 6302) an, der lokale Agent holt
 * immer nur EINEN ab, legt ihn als Eingabedatei ins Gerät, und das Ergebnis (6310) schließt
 * den Auftrag wieder (Zuordnung über die mitgeschickte Patientennummer 3000).
 *
 * queued → delivered → completed | cancelled
 *
 * Enthält PII (gdt, patient_name) nur bis zur Erledigung — danach gestrippt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_orders')) {
            return;
        }

        Schema::create('device_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('team_id')->index();
            $table->unsignedBigInteger('medical_device_id')->index();
            $table->unsignedBigInteger('patient_id')->nullable()->index();

            $table->string('status', 16)->default('queued')->index();

            // Zuordnungs-Key: das, was wir als 3000 schicken und im 6310 zurückerwarten.
            $table->string('patient_number', 64)->nullable()->index();

            // TRANSIENTE PII (verschlüsselt) — wird bei Erledigung/Abbruch gestrippt.
            $table->text('gdt')->nullable();            // fertige Eingabedatei (base64, ISO-8859-1)
            $table->text('patient_name')->nullable();   // Anzeige in der Warteliste

            $table->string('test_method', 32)->nullable();   // 8402, z.B. AUDI
            $table->unsignedBigInteger('device_reading_id')->nullable()->index();

            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['medical_device_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_orders');
    }
};
