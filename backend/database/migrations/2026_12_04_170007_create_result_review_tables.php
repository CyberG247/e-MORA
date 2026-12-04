<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('result_document_submissions', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->foreignId('evidence_file_id')->constrained('evidence_files')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('ward_id')->constrained('wards')->restrictOnDelete();
            $table->foreignId('polling_unit_id')->nullable()->constrained('polling_units')->nullOnDelete();
            $table->string('stated_location_text', 255);
            $table->string('stated_source', 150);
            $table->string('document_type', 80)->default('observer_tally_sheet');
            $table->timestamp('received_at');
            $table->string('verification_status', 40)->default('submitted')->index();
            $table->boolean('discrepancy_flagged')->default(false)->index();
            $table->text('discrepancy_summary')->nullable();
            $table->boolean('is_official_result')->default(false);
            $table->timestamps();

            $table->index(['polling_unit_id', 'verification_status'], 'rds_pu_status_idx');
        });

        Schema::create('result_document_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('result_document_submissions')->cascadeOnDelete();
            $table->string('entry_key', 100);
            $table->string('entry_label', 150);
            $table->string('recorded_value_raw', 60);
            $table->unsignedInteger('recorded_numeric_value')->nullable();
            $table->foreignId('transcribed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('transcription_notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['submission_id', 'entry_key']);
        });

        Schema::create('review_records', function (Blueprint $table) {
            $table->id();
            $table->string('reviewable_type', 150);
            $table->unsignedBigInteger('reviewable_id');
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('previous_status', 60);
            $table->string('new_status', 60);
            $table->string('decision', 40);
            $table->text('rationale');
            $table->boolean('ai_advisory_referenced')->default(false);
            $table->char('correlation_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['reviewable_type', 'reviewable_id', 'created_at'], 'rr_morph_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_records');
        Schema::dropIfExists('result_document_entries');
        Schema::dropIfExists('result_document_submissions');
    }
};
