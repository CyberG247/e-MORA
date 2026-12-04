<?php

namespace Database\Factories;

use App\Models\EvidenceFile;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EvidenceFile>
 */
class EvidenceFileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'client_uuid' => (string) Str::uuid(),
            'uploader_user_id' => User::factory(),
            'state_id' => State::factory(),
            'lga_id' => LocalGovernmentArea::factory(),
            'original_filename' => 'sample.jpg',
            'mime_type' => 'image/jpeg',
            'detected_magic_mime' => 'image/jpeg',
            'size_bytes' => 1024,
            'sha256_hash' => hash('sha256', Str::random(32)),
            'hash_recorded_at' => now(),
            'original_storage_path' => '2026/12/sample.jpg',
            'scan_status' => 'clean',
            'scan_engine' => 'signature',
            'scanned_at' => now(),
            'uploaded_at' => now(),
            'is_locked' => true,
        ];
    }
}
