<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_files', function (Blueprint $table) {
            $table->id();
            $table->char('public_id', 36)->unique();
            $table->char('client_uuid', 36)->nullable()->unique();
            $table->foreignId('uploader_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->foreignId('observation_id')->nullable()->constrained('observations')->nullOnDelete();
            $table->foreignId('incident_id')->nullable()->constrained('incidents')->nullOnDelete();
            $table->string('original_filename', 255);
            $table->string('mime_type', 100);
            $table->string('detected_magic_mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256_hash', 64)->index();
            $table->timestamp('hash_recorded_at');
            $table->string('quarantine_path', 500)->nullable();
            $table->string('original_storage_path', 500);
            $table->string('preview_storage_path', 500)->nullable();
            $table->string('scan_status', 24)->default('pending')->index();
            $table->string('scan_engine', 80)->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('uploaded_at');
            $table->boolean('is_locked')->default(true);
            $table->timestamps();
        });

        Schema::create('evidence_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evidence_file_id')->constrained('evidence_files')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('access_type', 32)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('justification', 255)->nullable();
            $table->char('correlation_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('chain_of_custody_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evidence_file_id')->constrained('evidence_files')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('custody_event', 40)->index();
            $table->char('sha256_at_event', 64);
            $table->string('storage_location', 255);
            $table->text('notes')->nullable();
            $table->char('correlation_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chain_of_custody_records');
        Schema::dropIfExists('evidence_access_logs');
        Schema::dropIfExists('evidence_files');
    }
};
