<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('public_id', 36)->unique()->after('id');
            $table->string('phone', 30)->nullable()->unique()->after('email');
            $table->text('mfa_secret')->nullable()->after('password');
            $table->text('mfa_recovery_codes')->nullable()->after('mfa_secret');
            $table->timestamp('mfa_confirmed_at')->nullable()->after('mfa_recovery_codes');
            $table->string('account_status', 32)->default('pending_approval')->index()->after('mfa_confirmed_at');
            $table->foreignId('approved_by')->nullable()->after('account_status')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('expires_at')->nullable()->index()->after('approved_at');
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('expires_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->timestamp('password_changed_at')->nullable()->after('locked_until');
            $table->timestamp('last_login_at')->nullable()->after('password_changed_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->foreignId('assigned_state_id')->nullable()->after('last_login_ip')->constrained('states')->nullOnDelete();
            $table->foreignId('assigned_lga_id')->nullable()->after('assigned_state_id')->constrained('local_government_areas')->nullOnDelete();
            $table->foreignId('assigned_ward_id')->nullable()->after('assigned_lga_id')->constrained('wards')->nullOnDelete();
            $table->json('notification_preferences')->nullable()->after('assigned_ward_id');
            $table->softDeletes();
        });

        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('guard_name');
            $table->string('geo_scope_level', 32)->default('self')->after('description');
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->string('module', 60)->default('general')->index()->after('guard_name');
        });
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->dropColumn('module');
        });

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->dropColumn(['description', 'geo_scope_level']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropForeign(['assigned_state_id']);
            $table->dropForeign(['assigned_lga_id']);
            $table->dropForeign(['assigned_ward_id']);
            $table->dropColumn([
                'public_id',
                'phone',
                'mfa_secret',
                'mfa_recovery_codes',
                'mfa_confirmed_at',
                'account_status',
                'approved_by',
                'approved_at',
                'expires_at',
                'failed_login_attempts',
                'locked_until',
                'password_changed_at',
                'last_login_at',
                'last_login_ip',
                'assigned_state_id',
                'assigned_lga_id',
                'assigned_ward_id',
                'notification_preferences',
                'deleted_at',
            ]);
        });
    }
};
