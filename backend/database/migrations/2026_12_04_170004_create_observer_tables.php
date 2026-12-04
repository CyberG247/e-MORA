<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('observer_code', 40)->unique();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->foreignId('coordinator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('training_status', 24)->default('not_started')->index();
            $table->string('operational_status', 24)->default('pending')->index();
            $table->text('emergency_contact_encrypted')->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['state_id', 'lga_id', 'operational_status']);
        });

        Schema::create('observer_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('observer_profile_id')->constrained('observer_profiles')->restrictOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('supervisor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->boolean('is_current')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('training_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('observer_profile_id')->constrained('observer_profiles')->restrictOnDelete();
            $table->string('module_name', 150);
            $table->string('status', 24)->default('enrolled')->index();
            $table->decimal('score', 5, 2)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('certificate_ref', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_records');
        Schema::dropIfExists('observer_assignments');
        Schema::dropIfExists('observer_profiles');
    }
};
