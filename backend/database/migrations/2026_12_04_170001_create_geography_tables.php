<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(false)->index();
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->string('data_source', 190)->default('E-Mora Internal Record');
            $table->string('source_reference', 255)->nullable();
            $table->string('verification_status', 32)->default('unverified')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('local_government_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->string('data_source', 190)->default('E-Mora Internal Record');
            $table->string('source_reference', 255)->nullable();
            $table->string('verification_status', 32)->default('unverified')->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['state_id', 'code']);
            $table->unique(['state_id', 'name']);
        });

        Schema::create('wards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lga_id')->constrained('local_government_areas')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 150);
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->string('data_source', 190)->default('E-Mora Internal Record');
            $table->string('source_reference', 255)->nullable();
            $table->string('verification_status', 32)->default('unverified')->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['lga_id', 'code']);
        });

        Schema::create('polling_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained('wards')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 200);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('location_notes', 255)->nullable();
            $table->string('data_source', 190)->default('E-Mora Internal Record');
            $table->string('source_reference', 255)->nullable();
            $table->string('verification_status', 32)->default('unverified')->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ward_id', 'code']);
            $table->index(['latitude', 'longitude']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('polling_units');
        Schema::dropIfExists('wards');
        Schema::dropIfExists('local_government_areas');
        Schema::dropIfExists('states');
    }
};
