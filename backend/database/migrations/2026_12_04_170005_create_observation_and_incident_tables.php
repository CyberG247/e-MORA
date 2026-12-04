<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observations', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->char('client_uuid', 36)->unique();
            $table->foreignId('observer_profile_id')->nullable()->constrained('observer_profiles')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->string('category', 80)->index();
            $table->string('urgency', 20)->default('low')->index();
            $table->text('description');
            $table->timestamp('original_captured_at');
            $table->timestamp('received_at');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('location_consent_granted')->default(false);
            $table->string('verification_status', 40)->default('submitted')->index();
            $table->boolean('is_internal_non_official')->default(true);
            $table->json('ai_advisory_payload')->nullable();
            $table->timestamps();

            $table->index(['state_id', 'lga_id', 'verification_status', 'original_captured_at'], 'obs_geo_status_time_idx');
            $table->index(['observer_profile_id', 'created_at']);
        });

        Schema::create('incident_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->string('default_severity', 20)->default('medium');
            $table->unsignedInteger('default_sla_minutes')->default(60);
            $table->boolean('requires_legal_review')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->string('reference_code', 40)->unique();
            $table->char('client_uuid', 36)->unique();
            $table->foreignId('incident_category_id')->constrained('incident_categories')->restrictOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('observer_profile_id')->nullable()->constrained('observer_profiles')->nullOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description');
            $table->string('severity', 20)->default('medium')->index();
            $table->string('lifecycle_status', 32)->default('submitted')->index();
            $table->string('verification_status', 40)->default('submitted')->index();
            $table->unsignedInteger('people_affected_aggregate')->nullable();
            $table->boolean('immediate_safety_concern')->default(false)->index();
            $table->text('requested_response')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('location_consent_granted')->default(false);
            $table->timestamp('original_reported_at');
            $table->timestamp('received_at');
            $table->timestamp('sla_due_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('closure_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closure_approved_at')->nullable();
            $table->boolean('is_internal_non_official')->default(true);
            $table->json('ai_advisory_payload')->nullable();
            $table->timestamps();

            $table->index(['state_id', 'lga_id', 'lifecycle_status', 'severity'], 'inc_geo_life_sev_idx');
            $table->index(['verification_status', 'created_at']);
        });

        Schema::create('incident_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('assigned_to_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('role_context', 80)->default('incident_response_officer');
            $table->timestamp('assigned_at');
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('incident_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('visibility', 24)->default('internal');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('incident_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->restrictOnDelete();
            $table->foreignId('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('from_lifecycle_status', 40)->nullable();
            $table->string('to_lifecycle_status', 40);
            $table->string('from_verification_status', 40)->nullable();
            $table->string('to_verification_status', 40);
            $table->text('reason')->nullable();
            $table->char('correlation_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_status_histories');
        Schema::dropIfExists('incident_comments');
        Schema::dropIfExists('incident_assignments');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('incident_categories');
        Schema::dropIfExists('observations');
    }
};
