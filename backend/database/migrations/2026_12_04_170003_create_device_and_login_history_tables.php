<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('device_identifier_hash', 64);
            $table->string('device_name', 120);
            $table->string('platform', 20)->default('android');
            $table->string('os_version', 40)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->text('push_token_encrypted')->nullable();
            $table->string('approval_status', 24)->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_identifier_hash']);
        });

        Schema::create('user_login_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('attempted_identifier', 190);
            $table->string('outcome', 32)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->foreignId('device_registration_id')->nullable()->constrained('device_registrations')->nullOnDelete();
            $table->char('correlation_id', 36)->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_histories');
        Schema::dropIfExists('device_registrations');
    }
};
