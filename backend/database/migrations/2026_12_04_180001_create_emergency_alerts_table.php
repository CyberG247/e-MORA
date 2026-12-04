<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_alerts', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('observer_profile_id')->nullable()->constrained('observer_profiles')->nullOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->string('emergency_type', 60)->index();
            $table->string('priority', 20)->default('emergency');
            $table->string('status', 24)->default('active')->index();
            $table->text('summary');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('location_consent_granted')->default(false);
            $table->timestamp('triggered_at')->index();
            $table->foreignId('acknowledged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('acknowledgment_notes')->nullable();
            $table->boolean('is_internal_non_official')->default(true);
            $table->timestamps();

            $table->index(['state_id', 'lga_id', 'status', 'triggered_at'], 'emg_geo_status_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_alerts');
    }
};
