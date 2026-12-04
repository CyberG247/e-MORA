<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->string('channel', 24)->default('database');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 120)->index();
            $table->string('auditable_type', 150)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->json('metadata')->nullable();
            $table->char('correlation_id', 36)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64)->unique();
            $table->timestamp('created_at', 6)->useCurrent()->index();

            $table->index(['auditable_type', 'auditable_id', 'created_at'], 'audit_morph_time_idx');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 80)->index();
            $table->string('key', 120)->unique();
            $table->json('value');
            $table->boolean('is_encrypted')->default(false);
            $table->string('description', 255)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('operational_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('severity', 24)->default('info')->index();
            $table->foreignId('target_state_id')->nullable()->constrained('states')->nullOnDelete();
            $table->foreignId('target_lga_id')->nullable()->constrained('local_government_areas')->nullOnDelete();
            $table->json('target_roles')->nullable();
            $table->foreignId('published_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('synchronisation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('device_registration_id')->nullable()->constrained('device_registrations')->nullOnDelete();
            $table->char('batch_uuid', 36)->unique();
            $table->char('client_uuid', 36)->nullable()->index();
            $table->string('entity_type', 60);
            $table->unsignedInteger('items_received')->default(0);
            $table->unsignedInteger('items_accepted')->default(0);
            $table->unsignedInteger('items_deduplicated')->default(0);
            $table->unsignedInteger('items_rejected')->default(0);
            $table->json('error_summary')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('synchronisation_logs');
        Schema::dropIfExists('operational_announcements');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
    }
};
